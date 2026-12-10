<?php

namespace Tests\Feature;

use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacyImportBatchStatus;
use App\Enums\LegacySourceCollection;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\ConfirmedPayment;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\User;
use App\Support\Money\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegacyReconciliationDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_and_batch_detail_separate_staging_conversion_and_readiness_with_exact_negative_control_totals_and_zero_operational_writes(): void
    {
        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $batch = LegacyImportBatch::query()->sole();
        $viewer = User::factory()->create();
        $viewer->grantPermission(Permission::ViewMigrationReconciliation);

        $operationalCountsBefore = [
            'members' => Member::query()->count(),
            'membership_classifications' => MembershipClassification::query()->count(),
            'fiscal_years' => FiscalYear::query()->count(),
            'fee_schedules' => FeeSchedule::query()->count(),
            'balance_definitions' => BalanceDefinition::query()->count(),
            'obligations' => Obligation::query()->count(),
            'payment_submissions' => PaymentSubmission::query()->count(),
            'confirmed_payments' => ConfirmedPayment::query()->count(),
            'payment_allocations' => PaymentAllocation::query()->count(),
        ];

        $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/migration/reconciliation/index')
                ->has('batches', 1)
                ->where('batches.0.id', (string) $batch->id)
                ->where('batches.0.datasetId', 'synthetic-legacy-rehearsal-v1')
                ->where('batches.0.sourceSha256', $batch->source_sha256)
                ->where('batches.0.isSynthetic', true)
                ->where('batches.0.stagingCompleteness.isComplete', true)
                ->where('batches.0.stagingCompleteness.sourceRecordCount', 28)
                ->where('batches.0.stagingCompleteness.stagedRecordCount', 28)
                ->where('batches.0.conversionCompleteness.isStageOnly', true)
                ->where('batches.0.conversionCompleteness.convertedCount', 0)
                ->where(
                    'batches.0.conversionCompleteness.summaryBanner',
                    'Converted: 0 / 28 (Stage-only — no operational conversion executed)',
                )
                ->where('batches.0.productionMigrationReadiness.status', 'not_ready')
                ->where('batches.0.productionMigrationReadiness.label', 'Not Ready')
            );

        $detailResponse = $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/'.$batch->id)
            ->assertOk();

        $detailResponse->assertInertia(function (Assert $page) use ($batch): void {
            $page
                ->component('staff/migration/reconciliation/show')
                ->where('batch.id', (string) $batch->id)
                ->where('stagingCompleteness.isComplete', true)
                ->where('stagingCompleteness.sourceRecordCount', 28)
                ->where('stagingCompleteness.stagedRecordCount', 28)
                ->where('stagingCompleteness.sourceSha256', $batch->source_sha256)
                ->where('conversionCompleteness.isStageOnly', true)
                ->where('conversionCompleteness.convertedCount', 0)
                ->where('conversionCompleteness.convertedAmount', '0.00')
                ->where(
                    'conversionCompleteness.summaryBanner',
                    'Converted: 0 / 28 (Stage-only — no operational conversion executed)',
                )
                ->where('conversionCompleteness.operationalProvenance.membersCount', 0)
                ->where('conversionCompleteness.operationalProvenance.obligationsCount', 0)
                ->where('conversionCompleteness.operationalProvenance.confirmedPaymentsCount', 0)
                ->where('productionMigrationReadiness.status', 'not_ready')
                ->where('productionMigrationReadiness.label', 'Not Ready')
                ->where('productionMigrationReadiness.isSynthetic', true);

            $props = $page->toArray()['props'];

            $this->assertSame(
                28,
                $props['conversionCompleteness']['convertedCount']
                    + $props['conversionCompleteness']['unconvertedCount']
                    + $props['conversionCompleteness']['blockedByDiscrepancyCount'],
            );
            $this->assertGreaterThan(0, $props['conversionCompleteness']['blockedByDiscrepancyCount']);
            $this->assertGreaterThan(0, $props['conversionCompleteness']['unconvertedCount']);

            $collectionTotalsByName = [];
            foreach ($props['stagingCompleteness']['collectionTotals'] as $row) {
                $collectionTotalsByName[$row['collection']] = $row;
            }

            $this->assertSame(9, $collectionTotalsByName['users']['sourceRecordCount']);
            $this->assertSame(9, $collectionTotalsByName['users']['stagedRecordCount']);
            $this->assertNull($collectionTotalsByName['users']['totalAmount']);
            $this->assertSame(4, $collectionTotalsByName['member_category']['sourceRecordCount']);
            $this->assertSame(4, $collectionTotalsByName['member_category']['stagedRecordCount']);
            $this->assertSame(2, $collectionTotalsByName['payments']['sourceRecordCount']);
            $this->assertSame(2, $collectionTotalsByName['payments']['stagedRecordCount']);
            $this->assertSame('4700.00', $collectionTotalsByName['payments']['totalAmount']);
            $this->assertSame(3, $collectionTotalsByName['payments_archive_2024']['sourceRecordCount']);
            $this->assertSame(3, $collectionTotalsByName['payments_archive_2024']['stagedRecordCount']);
            $this->assertSame('1650.00', $collectionTotalsByName['payments_archive_2024']['totalAmount']);
            $this->assertTrue($collectionTotalsByName['payments_archive_2024']['hasNegativeAmount']);
            $this->assertSame(4, $collectionTotalsByName['user_payments']['sourceRecordCount']);
            $this->assertSame(4, $collectionTotalsByName['user_payments']['stagedRecordCount']);
            $this->assertSame('9700.00', $collectionTotalsByName['user_payments']['totalAmount']);
            $this->assertSame(2, $collectionTotalsByName['user_payments_archive_2024']['sourceRecordCount']);
            $this->assertSame(2, $collectionTotalsByName['user_payments_archive_2024']['stagedRecordCount']);
            $this->assertSame('-250.50', $collectionTotalsByName['user_payments_archive_2024']['totalAmount']);
            $this->assertTrue($collectionTotalsByName['user_payments_archive_2024']['hasNegativeAmount']);
            $this->assertSame(2, $collectionTotalsByName['balance']['sourceRecordCount']);
            $this->assertSame(2, $collectionTotalsByName['balance']['stagedRecordCount']);
            $this->assertSame('3300.00', $collectionTotalsByName['balance']['totalAmount']);
            $this->assertSame(2, $collectionTotalsByName['user_balance']['sourceRecordCount']);
            $this->assertSame(2, $collectionTotalsByName['user_balance']['stagedRecordCount']);
            $this->assertSame('3300.00', $collectionTotalsByName['user_balance']['totalAmount']);

            $statusTotalsByKey = [];
            foreach ($props['stagingCompleteness']['controlTotalsByStatus'] as $row) {
                $statusTotalsByKey[$row['collection'].'::'.($row['recordedStatus'] ?? 'NULL')] = $row;
            }

            $this->assertSame('7500.00', $statusTotalsByKey['user_payments::PAID']['totalAmount']);
            $this->assertSame('2200.00', $statusTotalsByKey['user_payments::PENDING']['totalAmount']);
            $this->assertSame('-250.50', $statusTotalsByKey['user_payments_archive_2024::PAID']['totalAmount']);
            $this->assertTrue($statusTotalsByKey['user_payments_archive_2024::PAID']['isNegative']);
            $this->assertSame('0.00', $statusTotalsByKey['user_payments_archive_2024::APPROVED']['totalAmount']);

            $blockerCodes = array_column($props['productionMigrationReadiness']['blockingReasons'], 'code');
            $this->assertContains('synthetic_dataset', $blockerCodes);
            $this->assertContains('conversion_not_executed', $blockerCodes);
            $this->assertContains('undispositioned_open_discrepancies', $blockerCodes);
            $this->assertContains('external_gates_unsigned', $blockerCodes);

            $gateCodes = array_column($props['productionMigrationReadiness']['externalGates'], 'code');
            $this->assertSame(['T-01', 'Q21', 'Q26', 'MEDIA_VERIFICATION'], $gateCodes);
        });

        $operationalCountsAfter = [
            'members' => Member::query()->count(),
            'membership_classifications' => MembershipClassification::query()->count(),
            'fiscal_years' => FiscalYear::query()->count(),
            'fee_schedules' => FeeSchedule::query()->count(),
            'balance_definitions' => BalanceDefinition::query()->count(),
            'obligations' => Obligation::query()->count(),
            'payment_submissions' => PaymentSubmission::query()->count(),
            'confirmed_payments' => ConfirmedPayment::query()->count(),
            'payment_allocations' => PaymentAllocation::query()->count(),
        ];

        $this->assertSame($operationalCountsBefore, $operationalCountsAfter);
    }

    public function test_filters_discrepancies_by_collection_code_classification_and_status(): void
    {
        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $batch = LegacyImportBatch::query()->sole();
        $viewer = User::factory()->create();
        $viewer->grantPermission(Permission::ViewMigrationReconciliation);

        $targetDiscrepancy = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPaymentsArchive2024)
            ->where('discrepancy_code', LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount)
            ->where('legacy_source_record_ref', '5001')
            ->sole();

        $targetDiscrepancy->update([
            'classification' => LegacyDiscrepancyClassification::SourceGap,
            'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap,
        ]);

        $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/'.$batch->id.'?collection=user_payments_archive_2024&code=negative_or_zero_archive_amount&classification=source_gap&status=accepted_source_gap')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/migration/reconciliation/show')
                ->where('filters.collection', 'user_payments_archive_2024')
                ->where('filters.code', 'negative_or_zero_archive_amount')
                ->where('filters.classification', 'source_gap')
                ->where('filters.status', 'accepted_source_gap')
                ->has('discrepancies', 1)
                ->where('discrepancies.0.id', (string) $targetDiscrepancy->id)
                ->where('discrepancies.0.legacySourceRecordRef', '5001')
                ->where('discrepancies.0.stagedRecord.recordedAmount', '-250.50')
            );

        $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/'.$batch->id.'?collection=invalid_table&code=bogus&classification=nope&status=bad')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.collection', 'all')
                ->where('filters.code', 'all')
                ->where('filters.classification', 'all')
                ->where('filters.status', 'all')
            );
    }

    public function test_conversion_completeness_cross_checks_live_operational_provenance_triples_across_members_obligations_and_confirmed_payments(): void
    {
        $batch = LegacyImportBatch::factory()->create([
            'dataset_id' => 'synthetic-provenance-check',
            'is_synthetic' => true,
            'status' => LegacyImportBatchStatus::Staged,
            'source_record_count' => 4,
            'staged_record_count' => 4,
            'converted_record_count' => 0,
            'source_collection_counts' => [
                'users' => 1,
                'user_balance' => 1,
                'user_payments' => 2,
            ],
        ]);

        LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::Users,
            'legacy_source_record_ref' => '101',
            'recorded_amount' => null,
        ]);

        LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::UserBalance,
            'legacy_source_record_ref' => '8001',
            'recorded_amount' => Money::fromDecimalString('1500.00'),
        ]);

        LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::UserPayments,
            'legacy_source_record_ref' => '5001',
            'recorded_amount' => Money::fromDecimalString('2500.00'),
        ]);

        LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::UserPayments,
            'legacy_source_record_ref' => '5002',
            'recorded_amount' => Money::fromDecimalString('1200.00'),
        ]);

        $member = Member::factory()->create([
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::Users->value,
            'legacy_source_record_ref' => '101',
        ]);

        $balanceDefinition = BalanceDefinition::factory()->create();
        Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => Money::fromDecimalString('1500.00'),
            'amount_owed' => Money::fromDecimalString('1500.00'),
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::UserBalance->value,
            'legacy_source_record_ref' => '8001',
        ]);

        $approver = User::factory()->create();
        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $approver->id,
        ]);
        $attempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $approver->id,
            'submitted_amount' => Money::fromDecimalString('2500.00'),
        ]);
        ConfirmedPayment::factory()->create([
            'payment_submission_id' => $submission->id,
            'payment_review_attempt_id' => $attempt->id,
            'member_id' => $member->id,
            'confirmed_amount' => Money::fromDecimalString('2500.00'),
            'approved_by_user_id' => $approver->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::UserPayments->value,
            'legacy_source_record_ref' => '5001',
        ]);

        $viewer = User::factory()->create();
        $viewer->grantPermission(Permission::ViewMigrationReconciliation);

        $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/'.$batch->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('conversionCompleteness.isStageOnly', false)
                ->where('conversionCompleteness.hasProvenanceMismatch', true)
                ->where('conversionCompleteness.convertedCount', 3)
                ->where('conversionCompleteness.unconvertedCount', 1)
                ->where('conversionCompleteness.blockedByDiscrepancyCount', 0)
                ->where('conversionCompleteness.convertedAmount', '4000.00')
                ->where('conversionCompleteness.unconvertedAmount', '1200.00')
                ->where('conversionCompleteness.operationalProvenance.membersCount', 1)
                ->where('conversionCompleteness.operationalProvenance.obligationsCount', 1)
                ->where('conversionCompleteness.operationalProvenance.confirmedPaymentsCount', 1)
                ->where('conversionCompleteness.operationalProvenance.obligationsTotalAmount', '1500.00')
                ->where('conversionCompleteness.operationalProvenance.confirmedPaymentsTotalAmount', '2500.00')
                ->where('productionMigrationReadiness.status', 'not_ready')
            );
    }

    public function test_non_synthetic_batch_reports_not_ready_when_open_conversion_defect_exists_and_updates_blockers_when_resolved(): void
    {
        $batch = LegacyImportBatch::factory()->create([
            'dataset_id' => 'candidate-cutover-check',
            'is_synthetic' => false,
            'status' => LegacyImportBatchStatus::Staged,
            'source_record_count' => 1,
            'staged_record_count' => 1,
            'converted_record_count' => 0,
            'source_collection_counts' => [
                'users' => 1,
            ],
        ]);

        $staged = LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::Users,
            'legacy_source_record_ref' => '101',
        ]);

        $discrepancy = LegacyReconciliationDiscrepancy::factory()->create([
            'batch_id' => $batch->id,
            'staged_record_id' => $staged->id,
            'legacy_source_collection' => LegacySourceCollection::Users,
            'legacy_source_record_ref' => '101',
            'discrepancy_code' => LegacyDiscrepancyCode::CompositeLegacyCategory,
            'classification' => LegacyDiscrepancyClassification::ConversionDefect,
            'disposition_status' => LegacyDiscrepancyDispositionStatus::Open,
        ]);

        $viewer = User::factory()->create();
        $viewer->grantPermission(Permission::ViewMigrationReconciliation);

        $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/'.$batch->id)
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                $props = $page->toArray()['props'];
                $blockerCodes = array_column($props['productionMigrationReadiness']['blockingReasons'], 'code');

                $this->assertSame('not_ready', $props['productionMigrationReadiness']['status']);
                $this->assertNotContains('synthetic_dataset', $blockerCodes);
                $this->assertContains('open_conversion_defects', $blockerCodes);
                $this->assertSame(1, $props['productionMigrationReadiness']['discrepancySummary']['unresolvedConversionDefects']);
            });

        $discrepancy->update([
            'disposition_status' => LegacyDiscrepancyDispositionStatus::Resolved,
        ]);

        $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/'.$batch->id)
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                $props = $page->toArray()['props'];
                $blockerCodes = array_column($props['productionMigrationReadiness']['blockingReasons'], 'code');

                $this->assertSame('not_ready', $props['productionMigrationReadiness']['status']);
                $this->assertNotContains('open_conversion_defects', $blockerCodes);
                $this->assertContains('conversion_not_executed', $blockerCodes);
                $this->assertContains('external_gates_unsigned', $blockerCodes);
                $this->assertSame(0, $props['productionMigrationReadiness']['discrepancySummary']['unresolvedConversionDefects']);
            });
    }

    public function test_per_collection_source_vs_staged_mismatch_marks_staging_incomplete_even_when_batch_aggregates_match(): void
    {
        $batch = LegacyImportBatch::factory()->create([
            'dataset_id' => 'synthetic-collection-mismatch',
            'is_synthetic' => true,
            'status' => LegacyImportBatchStatus::Staged,
            'source_record_count' => 2,
            'staged_record_count' => 2,
            'converted_record_count' => 0,
            'source_collection_counts' => [
                'users' => 1,
                'payments' => 1,
            ],
        ]);

        LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::Users,
            'legacy_source_record_ref' => '101',
            'recorded_amount' => null,
        ]);

        LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::Users,
            'legacy_source_record_ref' => '102',
            'recorded_amount' => null,
        ]);

        $viewer = User::factory()->create();
        $viewer->grantPermission(Permission::ViewMigrationReconciliation);

        $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/'.$batch->id)
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                $props = $page->toArray()['props'];

                $this->assertFalse($props['stagingCompleteness']['isComplete']);
                $this->assertStringContainsString('(incomplete)', $props['stagingCompleteness']['summaryLabel']);

                $collectionTotalsByName = [];
                foreach ($props['stagingCompleteness']['collectionTotals'] as $row) {
                    $collectionTotalsByName[$row['collection']] = $row;
                }

                $this->assertSame(1, $collectionTotalsByName['users']['sourceRecordCount']);
                $this->assertSame(2, $collectionTotalsByName['users']['stagedRecordCount']);
                $this->assertSame(1, $collectionTotalsByName['payments']['sourceRecordCount']);
                $this->assertSame(0, $collectionTotalsByName['payments']['stagedRecordCount']);

                $blockerCodes = array_column($props['productionMigrationReadiness']['blockingReasons'], 'code');
                $this->assertContains('staging_incomplete', $blockerCodes);
            });
    }
}
