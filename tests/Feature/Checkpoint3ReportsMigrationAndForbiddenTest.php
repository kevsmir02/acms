<?php

namespace Tests\Feature;

use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\Permission;
use App\Models\FiscalYear;
use App\Models\LegacyImportBatch;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Checkpoint3ReportsMigrationAndForbiddenTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_reconciliation_detail_paginates_discrepancies_deterministically_while_preserving_complete_batch_totals(): void
    {
        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $batch = LegacyImportBatch::query()->sole();
        $viewer = User::factory()->create();
        $viewer->grantPermission(Permission::ViewMigrationReconciliation);

        $page1Response = $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/'.$batch->id)
            ->assertOk();

        $page1Props = [];
        $page1Response->assertInertia(function (Assert $page) use (&$page1Props): void {
            $page
                ->component('staff/migration/reconciliation/show')
                ->where('pagination.currentPage', 1)
                ->where('pagination.perPage', 20)
                ->has('discrepancies', 20);

            $page1Props = $page->toArray()['props'];
        });

        $totalBatchDiscrepancies = $page1Props['productionMigrationReadiness']['discrepancySummary']['total'];
        $this->assertGreaterThan(20, $totalBatchDiscrepancies);
        $this->assertSame($totalBatchDiscrepancies, $page1Props['pagination']['total']);

        $page2Response = $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/'.$batch->id.'?page=2')
            ->assertOk();

        $page2Props = [];
        $page2Response->assertInertia(function (Assert $page) use (&$page2Props, $totalBatchDiscrepancies): void {
            $page
                ->where('pagination.currentPage', 2)
                ->where('pagination.total', $totalBatchDiscrepancies)
                ->where('productionMigrationReadiness.discrepancySummary.total', $totalBatchDiscrepancies);

            $page2Props = $page->toArray()['props'];
        });

        $page1Ids = array_column($page1Props['discrepancies'], 'id');
        $page2Ids = array_column($page2Props['discrepancies'], 'id');
        $this->assertSame([], array_values(array_intersect($page1Ids, $page2Ids)));
    }

    public function test_fr03_outstanding_report_remains_unpaginated_for_complete_print_and_pdf_output(): void
    {
        $reporter = User::factory()->create(['member_id' => null]);
        $reporter->grantPermission(Permission::ViewFinancialReports);

        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        for ($i = 1; $i <= 32; $i++) {
            $member = Member::factory()->create([
                'first_name' => 'ReportMember'.$i,
                'last_name' => sprintf('Unsettled%02d', $i),
                'pma_number' => sprintf('PMA-FR3-%04d', $i),
            ]);

            Obligation::factory()->create([
                'member_id' => $member->id,
                'obligation_kind' => ObligationKind::AnnualDues,
                'fiscal_year_id' => $fy->id,
                'original_amount_owed' => '2900.00',
                'amount_owed' => '2900.00',
                'status' => ObligationStatus::Active,
                'assigned_at' => CarbonImmutable::parse('2026-05-10 03:00:00', 'UTC')->addMinutes($i),
                'assigned_date_unknown' => false,
            ]);
        }

        $this->actingAs($reporter)
            ->get('/staff/finance/reports/outstanding?month=2026-05')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/reports/outstanding')
                ->has('rows', 32)
                ->where('summary.totalUnsettledCount', 32)
                ->where('summary.totalUnsettledAmountTotal', '92800.00')
            );
    }

    public function test_branded_403_preserves_http_403_and_json_denial_semantics(): void
    {
        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();

        $this->actingAs($memberUser)
            ->get('/staff/finance/reports/outstanding')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('errors/forbidden')
                ->where('homeUrl', '/profile')
            );

        $this->actingAs($memberUser)
            ->getJson('/staff/finance/reports/outstanding')
            ->assertForbidden();
    }
}
