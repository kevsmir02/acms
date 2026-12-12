<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\PmaRemittanceFiling;
use App\Models\User;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PmaRemittanceFilingAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_pma_remittance_filing_permissions_home_precedence_and_inertia_shared_flags(): void
    {
        $this->assertSame('pma.remittance_filings.view', Permission::ViewPmaRemittanceFilings->value);
        $this->assertSame('pma.remittance_filings.record', Permission::RecordPmaRemittanceFilings->value);
        $this->assertSame('pma.remittance_filings.link_requests', Permission::LinkCogsControlNumberRequests->value);

        $viewer = User::factory()->create(['member_id' => null]);
        $viewer->grantPermission(Permission::ViewPmaRemittanceFilings);

        $this->assertSame('staff.pma.remittance-filings.index', $viewer->permittedHomeRouteName());
        $this->assertSame('PMA Filings', $viewer->permittedHomeLabel());

        $recorderOnly = User::factory()->create(['member_id' => null]);
        $recorderOnly->grantPermission(Permission::RecordPmaRemittanceFilings);

        $this->assertSame('staff.pma.remittance-filings.create', $recorderOnly->permittedHomeRouteName());
        $this->assertSame('Record PMA Filing', $recorderOnly->permittedHomeLabel());

        $both = User::factory()->create(['member_id' => null]);
        $both->grantPermission(Permission::ViewPmaRemittanceFilings);
        $both->grantPermission(Permission::RecordPmaRemittanceFilings);
        $both->grantPermission(Permission::LinkCogsControlNumberRequests);

        $this->assertSame('staff.pma.remittance-filings.index', $both->permittedHomeRouteName());

        $request = Request::create('/profile');
        $request->setUserResolver(static fn (): User => $both);
        $shared = app(HandleInertiaRequests::class)->share($request);

        $this->assertTrue($shared['auth']['account']['canViewPmaRemittanceFilings']);
        $this->assertTrue($shared['auth']['account']['canRecordPmaRemittanceFilings']);
        $this->assertTrue($shared['auth']['account']['canLinkCogsControlNumberRequests']);

        $reportsOnly = User::factory()->create(['member_id' => null]);
        $reportsOnly->grantPermission(Permission::ViewFinancialReports);

        $reportsRequest = Request::create('/staff/finance/reports');
        $reportsRequest->setUserResolver(static fn (): User => $reportsOnly);
        $reportsShared = app(HandleInertiaRequests::class)->share($reportsRequest);

        $this->assertFalse($reportsShared['auth']['account']['canViewPmaRemittanceFilings']);
        $this->assertFalse($reportsShared['auth']['account']['canRecordPmaRemittanceFilings']);
        $this->assertFalse($reportsShared['auth']['account']['canLinkCogsControlNumberRequests']);
    }

    public function test_pma_remittance_filing_routes_enforce_server_side_permissions_and_hide_missing_ids_from_unauthorized_callers(): void
    {
        Storage::fake('pma_remittance_filings');

        $secretBytes = "%PDF-1.4\n%confidential-pma-filing\n%%EOF\n";
        $secretKey = '11111111-2222-4333-8444-555555555555.pdf';
        Storage::disk('pma_remittance_filings')->put($secretKey, $secretBytes);

        $recorder = User::factory()->create(['member_id' => null]);
        $recorder->grantPermission(Permission::RecordPmaRemittanceFilings);

        $filing = PmaRemittanceFiling::factory()->create([
            'evidence_mode' => 'private_artifact',
            'report_reference' => 'PMA-SECRET-REF-2026-06',
            'artifact_disk' => 'pma_remittance_filings',
            'artifact_storage_key' => $secretKey,
            'artifact_original_filename' => 'confidential-filing.pdf',
            'artifact_mime_type' => 'application/pdf',
            'artifact_size_bytes' => strlen($secretBytes),
            'artifact_sha256' => hash('sha256', $secretBytes),
            'external_custody_location' => null,
            'external_evidence_reference' => null,
            'external_reference_attribution' => null,
            'recorded_by_user_id' => $recorder->id,
        ]);

        $routes = [
            ['GET', '/staff/pma/remittance-filings'],
            ['GET', '/staff/pma/remittance-filings/create'],
            ['POST', '/staff/pma/remittance-filings'],
            ['GET', "/staff/pma/remittance-filings/{$filing->id}"],
            ['GET', "/staff/pma/remittance-filings/{$filing->id}/artifact"],
            ['GET', '/staff/pma/remittance-filings/99999999'],
            ['GET', '/staff/pma/remittance-filings/99999999/artifact'],
        ];

        foreach ($routes as [$method, $uri]) {
            $this->call($method, $uri)->assertRedirect('/login');
        }

        $outsider = User::factory()->create(['member_id' => null]);

        $rosterOnly = User::factory()->create(['member_id' => null]);
        $rosterOnly->grantPermission(Permission::BrowseRoster);

        $reportsOnly = User::factory()->create(['member_id' => null]);
        $reportsOnly->grantPermission(Permission::ViewFinancialReports);

        $verifierOnly = User::factory()->create(['member_id' => null]);
        $verifierOnly->grantPermission(Permission::VerifyPayments);

        foreach ([$outsider, $rosterOnly, $reportsOnly, $verifierOnly] as $unauthorized) {
            foreach ($routes as [$method, $uri]) {
                $response = $this->actingAs($unauthorized)->call($method, $uri);
                $response->assertForbidden();
                $response->assertDontSee('PMA-SECRET-REF-2026-06');
                $response->assertDontSee('confidential-pma-filing');
            }
        }

        $viewerOnly = User::factory()->create(['member_id' => null]);
        $viewerOnly->grantPermission(Permission::ViewPmaRemittanceFilings);

        $this->actingAs($viewerOnly)->get('/staff/pma/remittance-filings')->assertOk();
        $this->actingAs($viewerOnly)->get("/staff/pma/remittance-filings/{$filing->id}")->assertOk();
        $this->actingAs($viewerOnly)->get("/staff/pma/remittance-filings/{$filing->id}/artifact")->assertOk();
        $this->actingAs($viewerOnly)->get('/staff/pma/remittance-filings/99999999')->assertNotFound();
        $this->actingAs($viewerOnly)->get('/staff/pma/remittance-filings/99999999/artifact')->assertNotFound();
        $this->actingAs($viewerOnly)->get('/staff/pma/remittance-filings/create')->assertForbidden();
        $this->actingAs($viewerOnly)
            ->post('/staff/pma/remittance-filings', [
                'report_reference' => 'PMA-DENIED',
                'evidence_mode' => 'external_reference',
                'remittance_date_unknown' => '1',
                'filing_date_unknown' => '1',
                'external_custody_location' => 'Cabinet A',
                'external_evidence_reference' => 'Binder 1',
                'external_reference_attribution' => 'Treasurer',
            ])
            ->assertForbidden();

        $this->actingAs($recorder)->get('/staff/pma/remittance-filings/create')->assertOk();
        $this->actingAs($recorder)->get('/staff/pma/remittance-filings')->assertForbidden();
        $this->actingAs($recorder)->get("/staff/pma/remittance-filings/{$filing->id}")->assertForbidden();
        $this->actingAs($recorder)->get("/staff/pma/remittance-filings/{$filing->id}/artifact")->assertForbidden();
        $this->actingAs($recorder)
            ->post('/staff/pma/remittance-filings', [
                'report_reference' => 'PMA-RECORDER-ONLY-2026',
                'evidence_mode' => 'private_artifact',
                'remittance_date_unknown' => '1',
                'filing_date_unknown' => '1',
                'artifact_file' => UploadedFile::fake()->createWithContent('only.pdf', "%PDF-1.4\n%%EOF\n"),
            ])
            ->assertRedirect('/staff/pma/remittance-filings/create');
    }

    public function test_seeded_pma_filing_staff_land_on_pma_filings_and_viewer_cannot_open_create_form(): void
    {
        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $this->post('/login', [
            'email' => SyntheticFixtureSeeder::STAFF_PMA_FILING_RECORDER_EMAIL,
            'password' => SyntheticFixtureSeeder::DEFAULT_PASSWORD,
        ])->assertRedirect('/staff/pma/remittance-filings');
        $this->post('/logout')->assertRedirect('/login');

        $this->post('/login', [
            'email' => SyntheticFixtureSeeder::STAFF_PMA_FILING_REVIEWER_EMAIL,
            'password' => SyntheticFixtureSeeder::DEFAULT_PASSWORD,
        ])->assertRedirect('/staff/pma/remittance-filings');

        $seededReviewer = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_PMA_FILING_REVIEWER_EMAIL)
            ->firstOrFail();

        $this->actingAs($seededReviewer)
            ->get('/staff/pma/remittance-filings/create')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('errors/forbidden')
                ->where('homeUrl', '/staff/pma/remittance-filings')
                ->where('homeLabel', 'Return to PMA Filings')
            );
    }
}
