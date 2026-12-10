<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FiscalYearManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_constraints_enforce_june_first_to_may_thirty_first_and_uniqueness(): void
    {
        FiscalYear::factory()->forStartYear(2025)->create([
            'label' => 'FY 2025-2026',
        ]);

        $invalidRows = [
            ['label' => '   ', 'starts_on' => '2026-06-01', 'ends_on' => '2027-05-31', 'code' => '23514'],
            ['label' => 'Bad Start', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'code' => '23514'],
            ['label' => 'Bad End', 'starts_on' => '2026-06-01', 'ends_on' => '2027-05-30', 'code' => '23514'],
            ['label' => 'Two Year Span', 'starts_on' => '2026-06-01', 'ends_on' => '2028-05-31', 'code' => '23514'],
            ['label' => 'Reversed Span', 'starts_on' => '2027-06-01', 'ends_on' => '2026-05-31', 'code' => '23514'],
            ['label' => 'Duplicate Period', 'starts_on' => '2025-06-01', 'ends_on' => '2026-05-31', 'code' => '23505'],
            ['label' => '  fy 2025-2026  ', 'starts_on' => '2026-06-01', 'ends_on' => '2027-05-31', 'code' => '23505'],
        ];

        foreach ($invalidRows as $row) {
            try {
                DB::transaction(static function () use ($row): void {
                    DB::table('fiscal_years')->insert([
                        'label' => $row['label'],
                        'starts_on' => $row['starts_on'],
                        'ends_on' => $row['ends_on'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                });

                $this->fail(sprintf('Expected constraint error %s for "%s".', $row['code'], $row['label']));
            } catch (QueryException $exception) {
                $this->assertSame($row['code'], $exception->getCode());
            }
        }

        $this->assertSame(1, FiscalYear::query()->count());
    }

    public function test_fiscal_year_routes_deny_guests_members_outsiders_and_staff_without_finance_schedule_permission(): void
    {
        $designatedMember = Member::factory()->create([
            'membership_classification' => 'Life Member - Past President',
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberAccount = User::factory()->forMember($designatedMember)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $otherStaff = User::factory()->create(['member_id' => null]);
        $otherStaff->grantPermission(Permission::BrowseRoster);
        $otherStaff->grantPermission(Permission::ManageClassifications);

        $this->get('/staff/finance/fiscal-years')->assertRedirect('/login');
        $this->post('/staff/finance/fiscal-years', [
            'label' => 'FY 2026-2027',
            'starts_on' => '2026-06-01',
            'ends_on' => '2027-05-31',
        ])->assertRedirect('/login');

        foreach ([$memberAccount, $outsider, $otherStaff] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->get('/staff/finance/fiscal-years')
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->post('/staff/finance/fiscal-years', [
                    'label' => 'FY 2026-2027',
                    'starts_on' => '2026-06-01',
                    'ends_on' => '2027-05-31',
                ])
                ->assertForbidden();
        }

        $this->assertSame(0, FiscalYear::query()->count());
    }

    public function test_authorized_operator_lists_and_creates_fiscal_years_and_rejects_invalid_or_duplicate_periods(): void
    {
        $fy2024 = FiscalYear::factory()->forStartYear(2024)->create(['label' => 'FY 2024-2025']);
        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceSchedules);

        $this->actingAs($operator)
            ->get('/staff/finance/fiscal-years')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/fiscal-years/index')
                ->where('auth.account.canManageFinanceSchedules', true)
                ->has('fiscalYears', 2)
                ->where('fiscalYears.0', [
                    'id' => (string) $fy2025->id,
                    'label' => 'FY 2025-2026',
                    'startsOn' => '2025-06-01',
                    'endsOn' => '2026-05-31',
                    'feeScheduleCount' => 0,
                ])
                ->where('fiscalYears.1', [
                    'id' => (string) $fy2024->id,
                    'label' => 'FY 2024-2025',
                    'startsOn' => '2024-06-01',
                    'endsOn' => '2025-05-31',
                    'feeScheduleCount' => 0,
                ])
            );

        $this->actingAs($operator)
            ->from('/staff/finance/fiscal-years')
            ->post('/staff/finance/fiscal-years', [
                'label' => '  FY 2026-2027  ',
                'starts_on' => '2026-06-01',
                'ends_on' => '2027-05-31',
            ])
            ->assertRedirect('/staff/finance/fiscal-years')
            ->assertSessionHas('status', 'Fiscal year "FY 2026-2027" has been created.');

        $created = FiscalYear::query()->where('label', 'FY 2026-2027')->firstOrFail();
        $this->assertSame('2026-06-01', $created->starts_on->format('Y-m-d'));
        $this->assertSame('2027-05-31', $created->ends_on->format('Y-m-d'));

        $this->actingAs($operator)
            ->from('/staff/finance/fiscal-years')
            ->post('/staff/finance/fiscal-years', [
                'label' => 'Calendar 2027',
                'starts_on' => '2027-01-01',
                'ends_on' => '2027-12-31',
            ])
            ->assertRedirect('/staff/finance/fiscal-years')
            ->assertSessionHasErrors(['starts_on', 'ends_on']);

        $this->actingAs($operator)
            ->from('/staff/finance/fiscal-years')
            ->post('/staff/finance/fiscal-years', [
                'label' => 'Multi-Year Span',
                'starts_on' => '2027-06-01',
                'ends_on' => '2029-05-31',
            ])
            ->assertRedirect('/staff/finance/fiscal-years')
            ->assertSessionHasErrors('ends_on');

        $this->actingAs($operator)
            ->from('/staff/finance/fiscal-years')
            ->post('/staff/finance/fiscal-years', [
                'label' => '  fy 2026-2027  ',
                'starts_on' => '2027-06-01',
                'ends_on' => '2028-05-31',
            ])
            ->assertRedirect('/staff/finance/fiscal-years')
            ->assertSessionHasErrors('label');

        $this->actingAs($operator)
            ->from('/staff/finance/fiscal-years')
            ->post('/staff/finance/fiscal-years', [
                'label' => 'FY 2026-2027 Duplicate Dates',
                'starts_on' => '2026-06-01',
                'ends_on' => '2027-05-31',
            ])
            ->assertRedirect('/staff/finance/fiscal-years')
            ->assertSessionHasErrors('starts_on');

        $this->assertSame(3, FiscalYear::query()->count());

        $this->actingAs($operator)
            ->delete("/staff/finance/fiscal-years/{$created->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('fiscal_years', ['id' => $created->id]);
    }
}
