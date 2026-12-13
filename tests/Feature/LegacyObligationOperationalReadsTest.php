<?php

namespace Tests\Feature;

use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\Permission;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegacyObligationOperationalReadsTest extends TestCase
{
    use RefreshDatabase;

    public function test_converted_obligations_reconcile_across_member_ledger_staff_surfaces_separate_source_subtotals_fr03_undated_callout_and_reconciliation_dashboard(): void
    {
        $operator = User::factory()->create(['email' => 'operator.h3.reads@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);
        $operator->grantPermission(Permission::BrowseRoster);
        $operator->grantPermission(Permission::ManageFinanceAssessments);
        $operator->grantPermission(Permission::ViewFinancialReports);

        $tempRoot = sys_get_temp_dir().'/acms-h3-reads-'.uniqid('', true);
        mkdir($tempRoot, 0755, true);
        $manifestPath = $tempRoot.'/synthetic-h3-reads.json';

        file_put_contents($manifestPath, json_encode([
            'dataset_id' => 'synthetic-h3-reads-v1',
            'source_label' => 'Synthetic H3 Operational Reads Fixture',
            'is_synthetic' => true,
            'collections' => [
                'member_category' => [
                    ['id' => 1, 'name' => 'Regular Member', 'status' => 'ACTIVE'],
                ],
                'users' => [
                    [
                        'id' => 401,
                        'username' => 'syn_reads_401',
                        'first_name' => 'Sample',
                        'middle_name' => 'R',
                        'last_name' => 'Reconciled',
                        'pma_number' => 'SYN-PMA-0401',
                        'prc_number' => 'SYN-PRC-0401',
                        'member_category_id' => 1,
                        'category_name' => 'Regular Member',
                        'date_of_birth' => '1981-05-12',
                        'status' => 'ACTIVE',
                    ],
                ],
                'payments' => [
                    [
                        'id' => 3001,
                        'title' => 'FY 2025-2026 Regular Dues Bundle',
                        'amount' => '2500.00',
                        'status' => 'ACTIVE',
                        'is_bundled' => true,
                        'components' => null,
                    ],
                    [
                        'id' => 3002,
                        'title' => 'FY 2026-2027 Approved Exempt Dues',
                        'amount' => '0.00',
                        'status' => 'ACTIVE',
                        'is_bundled' => false,
                        'components' => [],
                    ],
                ],
                'payments_archive_2024' => [
                    [
                        'id' => 3001,
                        'title' => 'Archive Unspecified Year Bundle',
                        'amount' => '2000.00',
                        'status' => 'ARCHIVED',
                        'is_bundled' => true,
                        'components' => [],
                    ],
                    [
                        'id' => 3004,
                        'title' => 'Archived Credit Reversal',
                        'amount' => '-350.00',
                        'status' => 'ARCHIVED',
                        'is_bundled' => false,
                        'components' => [],
                    ],
                ],
                'user_payments' => [
                    [
                        'id' => 6001,
                        'user_id' => 401,
                        'payment_id' => 3001,
                        'amount_due' => '2500.00',
                        'amount_paid' => '2500.00',
                        'status' => 'PAID',
                        'assigned_at' => '2025-07-15 10:00:00',
                    ],
                    [
                        'id' => 6003,
                        'user_id' => 401,
                        'payment_id' => 3002,
                        'amount_due' => '0.00',
                        'amount_paid' => '0.00',
                        'status' => 'EXEMPT',
                        'assigned_at' => '2025-07-16 09:00:00',
                        'is_exempt' => true,
                        'exemption_rule_label' => 'Approved Emeritus Exemption',
                        'exemption_notes' => 'Resolution 2025-11.',
                        'exempt_components' => ['pma_dues', 'acms_dues'],
                    ],
                ],
                'user_payments_archive_2024' => [
                    [
                        'id' => 6001,
                        'user_id' => 401,
                        'payment_id' => 3001,
                        'amount_due' => '2000.00',
                        'amount_paid' => '0.00',
                        'status' => 'UNPAID',
                    ],
                    [
                        'id' => 6002,
                        'user_id' => 401,
                        'payment_id' => 3004,
                        'amount_due' => '-350.00',
                        'amount_paid' => '-350.00',
                        'status' => 'ARCHIVED',
                    ],
                ],
                'balance' => [
                    [
                        'id' => 7201,
                        'label' => 'Pre-2024 Dated Paper Balance',
                        'period_start' => '2023-06-01',
                        'period_end' => '2024-05-31',
                        'amount' => '1200.50',
                        'status' => 'ACTIVE',
                        'fiscal_boundary_ambiguous' => false,
                    ],
                    [
                        'id' => 7202,
                        'label' => 'Pre-2024 Undated Paper Balance',
                        'amount' => '850.25',
                        'status' => 'ACTIVE',
                        'fiscal_boundary_ambiguous' => false,
                    ],
                ],
                'user_balance' => [
                    [
                        'id' => 9101,
                        'user_id' => 401,
                        'balance_id' => 7201,
                        'covered_period' => '2023-06-01..2024-05-31',
                        'period_start' => '2023-06-01',
                        'period_end' => '2024-05-31',
                        'amount' => '1200.50',
                        'status' => 'UNPAID',
                        'assigned_at' => '2025-07-20 14:30:00',
                    ],
                    [
                        'id' => 9102,
                        'user_id' => 401,
                        'balance_id' => 7202,
                        'amount' => '850.25',
                        'status' => 'UNPAID',
                        'assigned_date_unknown' => true,
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        $originalRoot = config('acms.legacy_staging.approved_synthetic_root');
        config()->set('acms.legacy_staging.approved_synthetic_root', $tempRoot);

        try {
            $this->artisan('acms:stage-legacy-dataset', [
                'manifest' => $manifestPath,
                '--dataset' => 'synthetic-h3-reads-v1',
                '--synthetic' => true,
            ])->assertSuccessful();

            $batch = LegacyImportBatch::query()
                ->where('dataset_id', 'synthetic-h3-reads-v1')
                ->sole();

            $this->artisan('acms:convert-legacy-members', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H2-READS-01',
            ])->assertSuccessful();

            LegacyReconciliationDiscrepancy::query()
                ->where('batch_id', $batch->id)
                ->whereIn('discrepancy_code', [
                    LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount->value,
                    LegacyDiscrepancyCode::BalancePeriodBoundaryConflict->value,
                ])
                ->update([
                    'classification' => LegacyDiscrepancyClassification::SourceGap,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap,
                ]);

            $exitCode = Artisan::call('acms:convert-legacy-obligations', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H3-READS-01',
            ]);
            $this->assertSame(0, $exitCode, Artisan::output());

            $member = Member::query()
                ->where('legacy_source_dataset', $batch->dataset_id)
                ->where('legacy_source_record_ref', '401')
                ->sole();
            $memberUser = User::factory()->forMember($member)->create();

            $this->actingAs($memberUser)
                ->get('/obligations')
                ->assertOk()
                ->assertInertia(function (Assert $page): void {
                    $page
                        ->component('member/obligations')
                        ->where('summary.totalActiveCount', 6)
                        ->where('summary.unpaidCount', 4)
                        ->where('summary.paidCount', 0)
                        ->where('summary.totalUnpaidAmount', '6550.75');

                    $props = $page->toArray()['props'];
                    $bySource = [];
                    foreach ($props['summary']['provenanceSubtotals'] as $row) {
                        $bySource[$row['source']] = $row;
                    }

                    $this->assertSame(2, $bySource['paper_record']['count']);
                    $this->assertSame('2050.75', $bySource['paper_record']['totalAmount']);
                    $this->assertSame(2, $bySource['legacy_current']['count']);
                    $this->assertSame('2500.00', $bySource['legacy_current']['totalAmount']);
                    $this->assertSame(2, $bySource['legacy_archive']['count']);
                    $this->assertSame('1650.00', $bySource['legacy_archive']['totalAmount']);

                    $allObligations = [];
                    foreach ($props['groups'] as $group) {
                        foreach ($group['obligations'] as $item) {
                            $allObligations[] = $item;
                        }
                    }

                    $signed = collect($allObligations)->firstWhere('amountOwed', '-350.00');
                    $this->assertNotNull($signed);
                    $this->assertSame('no_payment_due', $signed['displayStatus']);
                    $this->assertFalse($signed['canSelectForSubmission']);
                    $this->assertSame('legacy_archive', $signed['provenanceSource']);
                    $this->assertTrue($signed['assignedDateUnknown']);

                    $exempt = collect($allObligations)->firstWhere('amountOwed', '0.00');
                    $this->assertNotNull($exempt);
                    $this->assertSame('no_payment_due', $exempt['displayStatus']);
                    $this->assertFalse($exempt['canSelectForSubmission']);
                    $this->assertSame('Approved Emeritus Exemption', $exempt['exemptionBasis']['ruleLabel'] ?? null);
                });

            $this->actingAs($operator)
                ->get('/staff/members/'.$member->id)
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('staff/members/show')
                    ->has('obligations', 6)
                );

            $this->actingAs($operator)
                ->get('/staff/finance/assessments')
                ->assertOk()
                ->assertInertia(function (Assert $page): void {
                    $page
                        ->component('staff/finance/assessments/index')
                        ->where('summary.activeCount', 6)
                        ->where('summary.totalActiveAmountOwed', '6200.75');

                    $props = $page->toArray()['props'];
                    $bySource = [];
                    foreach ($props['summary']['provenanceSubtotals'] as $row) {
                        $bySource[$row['source']] = $row;
                    }

                    $this->assertSame(2, $bySource['paper_record']['count']);
                    $this->assertSame('2050.75', $bySource['paper_record']['totalAmount']);
                    $this->assertSame(2, $bySource['legacy_current']['count']);
                    $this->assertSame('2500.00', $bySource['legacy_current']['totalAmount']);
                    $this->assertSame(2, $bySource['legacy_archive']['count']);
                    $this->assertSame('1650.00', $bySource['legacy_archive']['totalAmount']);
                });

            $this->actingAs($operator)
                ->get('/staff/finance/reports/outstanding?month=2025-07')
                ->assertOk()
                ->assertInertia(function (Assert $page): void {
                    $page
                        ->component('staff/finance/reports/outstanding')
                        ->has('rows', 2)
                        ->where('summary.totalUnsettledCount', 2)
                        ->where('summary.totalUnsettledAmountTotal', '3700.50')
                        ->where('summary.historicalBalancesCount', 2)
                        ->where('summary.historicalBalancesAmountTotal', '3700.50')
                        ->where('reconciliation.hasUndatedRecords', true)
                        ->where('reconciliation.recordCount', 2)
                        ->where('reconciliation.monetaryTotal', '2850.25');

                    $props = $page->toArray()['props'];

                    $monthBySource = [];
                    foreach ($props['summary']['provenanceSubtotals'] as $row) {
                        $monthBySource[$row['source']] = $row;
                    }
                    $this->assertSame(1, $monthBySource['paper_record']['count']);
                    $this->assertSame('1200.50', $monthBySource['paper_record']['amountTotal']);
                    $this->assertSame(1, $monthBySource['legacy_current']['count']);
                    $this->assertSame('2500.00', $monthBySource['legacy_current']['amountTotal']);
                    $this->assertSame(0, $monthBySource['legacy_archive']['count']);
                    $this->assertSame('0.00', $monthBySource['legacy_archive']['amountTotal']);

                    $undatedBySource = [];
                    foreach ($props['reconciliation']['provenanceSubtotals'] as $row) {
                        $undatedBySource[$row['source']] = $row;
                    }
                    $this->assertSame(1, $undatedBySource['paper_record']['count']);
                    $this->assertSame('850.25', $undatedBySource['paper_record']['amountTotal']);
                    $this->assertSame(0, $undatedBySource['legacy_current']['count']);
                    $this->assertSame('0.00', $undatedBySource['legacy_current']['amountTotal']);
                    $this->assertSame(1, $undatedBySource['legacy_archive']['count']);
                    $this->assertSame('2000.00', $undatedBySource['legacy_archive']['amountTotal']);
                });

            $this->actingAs($operator)
                ->get('/staff/migration/reconciliation/'.$batch->id)
                ->assertOk()
                ->assertInertia(function (Assert $page): void {
                    $page
                        ->component('staff/migration/reconciliation/show')
                        ->where('conversionCompleteness.operationalProvenance.membersCount', 1)
                        ->where('conversionCompleteness.operationalProvenance.obligationsCount', 6)
                        ->where('conversionCompleteness.operationalProvenance.obligationsTotalAmount', '6200.75')
                        ->where('conversionCompleteness.operationalProvenance.confirmedPaymentsCount', 0)
                        ->where('productionMigrationReadiness.status', 'not_ready');

                    $props = $page->toArray()['props'];
                    $bySource = [];
                    foreach ($props['conversionCompleteness']['operationalProvenance']['obligationsByProvenanceSource'] as $row) {
                        $bySource[$row['source']] = $row;
                    }

                    $this->assertSame(2, $bySource['paper_record']['count']);
                    $this->assertSame('2050.75', $bySource['paper_record']['totalAmount']);
                    $this->assertSame(1, $bySource['paper_record']['datedCount']);
                    $this->assertSame('1200.50', $bySource['paper_record']['datedTotalAmount']);
                    $this->assertSame(1, $bySource['paper_record']['undatedCount']);
                    $this->assertSame('850.25', $bySource['paper_record']['undatedTotalAmount']);
                    $this->assertFalse($bySource['paper_record']['hasNegativeAmount']);

                    $this->assertSame(2, $bySource['legacy_current']['count']);
                    $this->assertSame('2500.00', $bySource['legacy_current']['totalAmount']);
                    $this->assertSame(2, $bySource['legacy_current']['datedCount']);
                    $this->assertSame(0, $bySource['legacy_current']['undatedCount']);

                    $this->assertSame(2, $bySource['legacy_archive']['count']);
                    $this->assertSame('1650.00', $bySource['legacy_archive']['totalAmount']);
                    $this->assertSame(0, $bySource['legacy_archive']['datedCount']);
                    $this->assertSame(2, $bySource['legacy_archive']['undatedCount']);
                    $this->assertSame('1650.00', $bySource['legacy_archive']['undatedTotalAmount']);
                    $this->assertTrue($bySource['legacy_archive']['hasNegativeAmount']);

                    $scopes = array_column($props['conversionRuns']['runs'], 'scope');
                    $this->assertContains('obligations', $scopes);
                    $this->assertContains('members', $scopes);
                });
        } finally {
            config()->set('acms.legacy_staging.approved_synthetic_root', $originalRoot);
            @unlink($manifestPath);
            @rmdir($tempRoot);
        }
    }
}
