<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\PmaRemittanceFiling;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReturnedControlNumberAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_returned_control_permissions_home_precedence_and_inertia_shared_flags(): void
    {
        $this->assertSame('pma.returned_controls.view', Permission::ViewReturnedControlNumbers->value);
        $this->assertSame('pma.returned_controls.record', Permission::RecordReturnedControlNumbers->value);

        $viewer = User::factory()->create(['member_id' => null]);
        $viewer->grantPermission(Permission::ViewReturnedControlNumbers);

        $this->assertSame('staff.pma.returned-controls.index', $viewer->permittedHomeRouteName());
        $this->assertSame('Returned Controls', $viewer->permittedHomeLabel());

        $recorderOnly = User::factory()->create(['member_id' => null]);
        $recorderOnly->grantPermission(Permission::RecordReturnedControlNumbers);

        $this->assertSame('staff.pma.returned-controls.create', $recorderOnly->permittedHomeRouteName());
        $this->assertSame('Record Returned Control', $recorderOnly->permittedHomeLabel());

        $both = User::factory()->create(['member_id' => null]);
        $both->grantPermission(Permission::ViewReturnedControlNumbers);
        $both->grantPermission(Permission::RecordReturnedControlNumbers);

        $this->assertSame('staff.pma.returned-controls.index', $both->permittedHomeRouteName());

        $request = Request::create('/profile');
        $request->setUserResolver(static fn (): User => $both);
        $shared = app(HandleInertiaRequests::class)->share($request);

        $this->assertTrue($shared['auth']['account']['canViewReturnedControlNumbers']);
        $this->assertTrue($shared['auth']['account']['canRecordReturnedControlNumbers']);

        $filingsOnly = User::factory()->create(['member_id' => null]);
        $filingsOnly->grantPermission(Permission::ViewPmaRemittanceFilings);

        $filingsRequest = Request::create('/staff/pma/remittance-filings');
        $filingsRequest->setUserResolver(static fn (): User => $filingsOnly);
        $filingsShared = app(HandleInertiaRequests::class)->share($filingsRequest);

        $this->assertFalse($filingsShared['auth']['account']['canViewReturnedControlNumbers']);
        $this->assertFalse($filingsShared['auth']['account']['canRecordReturnedControlNumbers']);
    }

    public function test_returned_control_routes_enforce_server_side_permissions_and_hide_missing_ids_from_unauthorized_callers(): void
    {
        $recorder = User::factory()->create(['member_id' => null]);
        $recorder->grantPermission(Permission::RecordReturnedControlNumbers);

        $member = Member::factory()->create();
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $filing = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $recorder->id,
        ]);

        $record = ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-SECRET-CN-2026-9001',
            'control_number_normalized' => 'pma-secret-cn-2026-9001',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'pma_remittance_filing_id' => $filing->id,
            'encoded_by_user_id' => $recorder->id,
        ]);

        $routes = [
            ['GET', '/staff/pma/returned-controls'],
            ['GET', '/staff/pma/returned-controls/create'],
            ['POST', '/staff/pma/returned-controls'],
            ['GET', "/staff/pma/returned-controls/{$record->id}"],
            ['GET', '/staff/pma/returned-controls/99999999'],
            ['GET', '/staff/pma/returned-controls/non-numeric'],
        ];

        foreach ($routes as [$method, $uri]) {
            $this->call($method, $uri)->assertRedirect('/login');
        }

        $outsider = User::factory()->create(['member_id' => null]);

        $rosterOnly = User::factory()->create(['member_id' => null]);
        $rosterOnly->grantPermission(Permission::BrowseRoster);

        $reportsOnly = User::factory()->create(['member_id' => null]);
        $reportsOnly->grantPermission(Permission::ViewFinancialReports);

        $filingsOnly = User::factory()->create(['member_id' => null]);
        $filingsOnly->grantPermission(Permission::ViewPmaRemittanceFilings);
        $filingsOnly->grantPermission(Permission::RecordPmaRemittanceFilings);

        foreach ([$outsider, $rosterOnly, $reportsOnly, $filingsOnly] as $unauthorized) {
            foreach ($routes as [$method, $uri]) {
                $response = $this->actingAs($unauthorized)->call($method, $uri);
                $response->assertForbidden();
                $response->assertDontSee('PMA-SECRET-CN-2026-9001');
            }
        }

        $viewerOnly = User::factory()->create(['member_id' => null]);
        $viewerOnly->grantPermission(Permission::ViewReturnedControlNumbers);

        $this->actingAs($viewerOnly)->get('/staff/pma/returned-controls')->assertOk();
        $this->actingAs($viewerOnly)->get("/staff/pma/returned-controls/{$record->id}")->assertOk();
        $this->actingAs($viewerOnly)->get('/staff/pma/returned-controls/99999999')->assertNotFound();
        $this->actingAs($viewerOnly)->get('/staff/pma/returned-controls/non-numeric')->assertNotFound();
        $this->actingAs($viewerOnly)->get('/staff/pma/returned-controls/create')->assertForbidden();
        $this->actingAs($viewerOnly)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'PMA-CN-DENIED-01',
                'return_source' => 'PMA National Email Batch #1',
                'member_id' => (string) $member->id,
                'fiscal_year_id' => (string) $fiscalYear->id,
                'external_return_date_unknown' => '1',
                'external_issuance_date_unknown' => '1',
                'remittance_linkage_mode' => 'evidenced_remittance',
                'pma_remittance_filing_id' => (string) $filing->id,
            ])
            ->assertForbidden();

        $this->assertSame(1, ReturnedControlNumber::query()->count());

        $this->actingAs($recorder)->get('/staff/pma/returned-controls/create')->assertOk();
        $this->actingAs($recorder)->get('/staff/pma/returned-controls')->assertForbidden();
        $this->actingAs($recorder)->get("/staff/pma/returned-controls/{$record->id}")->assertForbidden();
        $this->actingAs($recorder)->get('/staff/pma/returned-controls/99999999')->assertForbidden();

        $this->actingAs($recorder)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'PMA-CN-RECORDER-ONLY-01',
                'return_source' => 'PMA National COGS Return Email Batch #22',
                'member_id' => (string) $member->id,
                'fiscal_year_id' => (string) $fiscalYear->id,
                'external_return_date' => '2026-07-15',
                'external_return_date_unknown' => '0',
                'external_issuance_date_unknown' => '1',
                'remittance_linkage_mode' => 'evidenced_remittance',
                'pma_remittance_filing_id' => (string) $filing->id,
            ])
            ->assertRedirect('/staff/pma/returned-controls/create');

        $this->assertSame(2, ReturnedControlNumber::query()->count());
    }

    public function test_seeded_returned_control_staff_land_on_returned_controls_and_viewer_cannot_open_create_form(): void
    {
        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $this->post('/login', [
            'email' => SyntheticFixtureSeeder::STAFF_PMA_RETURNED_CONTROLS_EMAIL,
            'password' => SyntheticFixtureSeeder::DEFAULT_PASSWORD,
        ])->assertRedirect('/staff/pma/returned-controls');
        $this->post('/logout')->assertRedirect('/login');

        $this->post('/login', [
            'email' => SyntheticFixtureSeeder::STAFF_PMA_RETURNED_CONTROLS_VIEWER_EMAIL,
            'password' => SyntheticFixtureSeeder::DEFAULT_PASSWORD,
        ])->assertRedirect('/staff/pma/returned-controls');

        $seededViewer = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_PMA_RETURNED_CONTROLS_VIEWER_EMAIL)
            ->firstOrFail();

        $this->actingAs($seededViewer)
            ->get('/staff/pma/returned-controls/create')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('errors/forbidden')
                ->where('homeUrl', '/staff/pma/returned-controls')
                ->where('homeLabel', 'Return to Returned Controls')
            );
    }
}
