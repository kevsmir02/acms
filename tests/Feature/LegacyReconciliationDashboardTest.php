<?php

namespace Tests\Feature;

use App\Enums\LegacyConversionState;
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
                ->where('batches.0.stagingCompleteness.sourceRecordCount', 35)
                ->where('batches.0.stagingCompleteness.stagedRecordCount', 35)
                ->where('batches.0.conversionCompleteness.isStageOnly', true)
                ->where('batches.0.conversionCompleteness.convertedCount', 0)
                ->where(
                    'batches.0.conversionCompleteness.summaryBanner',
                    'Converted: 0 / 35 (Stage-only — no operational conversion executed)',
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
                ->where('stagingCompleteness.allMonetaryTotalsMatch', true)
                ->where('stagingCompleteness.sourceRecordCount', 35)
                ->where('stagingCompleteness.stagedRecordCount', 35)
                ->where('stagingCompleteness.sourceSha256', $batch->source_sha256)
                ->where('conversionCompleteness.isStageOnly', true)
                ->where('conversionCompleteness.convertedCount', 0)
                ->where('conversionCompleteness.convertedAmount', '0.00')
                ->where(
                    'conversionCompleteness.summaryBanner',
                    'Converted: 0 / 35 (Stage-only — no operational conversion executed)',
                )
                ->where('conversionCompleteness.operationalProvenance.membersCount', 0)
                ->where('conversionCompleteness.operationalProvenance.obligationsCount', 0)
                ->where('conversionCompleteness.operationalProvenance.confirmedPaymentsCount', 0)
                ->where('productionMigrationReadiness.status', 'not_ready')
                ->where('productionMigrationReadiness.label', 'Not Ready')
                ->where('productionMigrationReadiness.isSynthetic', true);

            $props = $page->toArray()['props'];

            $this->assertSame(
                35,
                $props['conversionCompleteness']['convertedCount']
                    + $props['conversionCompleteness']['unconvertedCount']
                    + $props['conversionCompleteness']['blockedByDiscrepancyCount'],
            );
            $this->assertGreaterThan(0, $props['conversionCompleteness']['blockedByDiscrepancyCount']);
            $this->assertGreaterThan(0, $props['conversionCompleteness']['unconvertedCount']);
            $this->assertCount(21, $props['filterOptions']['codes']);
            $this->assertSame(LegacyDiscrepancyCode::values(), $props['filterOptions']['codes']);

            $this->assertSame(35, $props['conversionCompleteness']['stagedCount']);
            $this->assertSame(0, $props['conversionCompleteness']['operationalCount']);
            $this->assertSame(
                $props['conversionCompleteness']['unconvertedCount'],
                $props['conversionCompleteness']['resolvedCount'],
            );
            $this->assertSame(0, $props['conversionCompleteness']['dispositionOnlyNotConvertedCount']);
            $this->assertSame(0, $props['conversionCompleteness']['operationalProvenance']['paymentSubmissionsCount']);

            $this->assertSame(8, $props['sourceInventory']['expectedCollectionCount']);
            $this->assertSame(8, $props['sourceInventory']['presentCollectionCount']);
            $this->assertSame([], $props['sourceInventory']['missingCollections']);
            $this->assertCount(8, $props['sourceInventory']['collections']);
            $this->assertSame(35, $props['sourceInventory']['totals']['sourceCount']);
            $this->assertSame(35, $props['sourceInventory']['totals']['stagedCount']);
            $this->assertSame(0, $props['sourceInventory']['totals']['operationalCount']);
            $this->assertSame(0, $props['sourceInventory']['totals']['mappedCount']);
            $this->assertSame(0, $props['sourceInventory']['totals']['missingCount']);
            $this->assertSame(0, $props['sourceInventory']['totals']['explicitlyExcludedCount']);
            $this->assertSame(
                35,
                $props['sourceInventory']['totals']['mappedCount']
                    + $props['sourceInventory']['totals']['unresolvedCount']
                    + $props['sourceInventory']['totals']['preservedCount']
                    + $props['sourceInventory']['totals']['missingCount']
                    + $props['sourceInventory']['totals']['explicitlyExcludedCount'],
            );
            $this->assertSame(6, $props['sourceInventory']['identityCandidates']['totalCount']);
            $this->assertSame(6, $props['sourceInventory']['identityCandidates']['unresolvedCount']);
            $this->assertSame(0, $props['sourceInventory']['identityCandidates']['resolvedCount']);

            $this->assertTrue($props['chronologySummary']['noFabricatedMonths']);
            $this->assertSame(0, $props['chronologySummary']['fabricatedMonthsCount']);
            $this->assertSame(13, $props['chronologySummary']['totals']['inspectedRowsCount']);
            $this->assertSame(13, $props['chronologySummary']['totals']['rowsWithMissingChronologyCount']);
            $this->assertSame(5, $props['chronologySummary']['totals']['submissionPaymentOnlyCount']);
            $this->assertCount(3, $props['chronologySummary']['collections']);

            $collectionTotalsByName = [];
            foreach ($props['stagingCompleteness']['collectionTotals'] as $row) {
                $collectionTotalsByName[$row['collection']] = $row;
            }

            $this->assertSame(9, $collectionTotalsByName['users']['sourceRecordCount']);
            $this->assertSame(9, $collectionTotalsByName['users']['stagedRecordCount']);
            $this->assertNull($collectionTotalsByName['users']['sourceTotalAmount']);
            $this->assertNull($collectionTotalsByName['users']['totalAmount']);
            $this->assertTrue($collectionTotalsByName['users']['amountsMatch']);
            $this->assertSame(4, $collectionTotalsByName['member_category']['sourceRecordCount']);
            $this->assertSame(4, $collectionTotalsByName['member_category']['stagedRecordCount']);
            $this->assertNull($collectionTotalsByName['member_category']['sourceTotalAmount']);
            $this->assertTrue($collectionTotalsByName['member_category']['amountsMatch']);
            $this->assertSame(3, $collectionTotalsByName['payments']['sourceRecordCount']);
            $this->assertSame(3, $collectionTotalsByName['payments']['stagedRecordCount']);
            $this->assertSame('7200.00', $collectionTotalsByName['payments']['sourceTotalAmount']);
            $this->assertSame('7200.00', $collectionTotalsByName['payments']['totalAmount']);
            $this->assertTrue($collectionTotalsByName['payments']['amountsMatch']);
            $this->assertSame(4, $collectionTotalsByName['payments_archive_2024']['sourceRecordCount']);
            $this->assertSame(4, $collectionTotalsByName['payments_archive_2024']['stagedRecordCount']);
            $this->assertSame('3450.00', $collectionTotalsByName['payments_archive_2024']['sourceTotalAmount']);
            $this->assertSame('3450.00', $collectionTotalsByName['payments_archive_2024']['totalAmount']);
            $this->assertTrue($collectionTotalsByName['payments_archive_2024']['amountsMatch']);
            $this->assertTrue($collectionTotalsByName['payments_archive_2024']['hasNegativeAmount']);
            $this->assertSame(6, $collectionTotalsByName['user_payments']['sourceRecordCount']);
            $this->assertSame(6, $collectionTotalsByName['user_payments']['stagedRecordCount']);
            $this->assertSame('14700.00', $collectionTotalsByName['user_payments']['sourceTotalAmount']);
            $this->assertSame('14700.00', $collectionTotalsByName['user_payments']['totalAmount']);
            $this->assertTrue($collectionTotalsByName['user_payments']['amountsMatch']);
            $this->assertSame(3, $collectionTotalsByName['user_payments_archive_2024']['sourceRecordCount']);
            $this->assertSame(3, $collectionTotalsByName['user_payments_archive_2024']['stagedRecordCount']);
            $this->assertSame('1549.50', $collectionTotalsByName['user_payments_archive_2024']['sourceTotalAmount']);
            $this->assertSame('1549.50', $collectionTotalsByName['user_payments_archive_2024']['totalAmount']);
            $this->assertTrue($collectionTotalsByName['user_payments_archive_2024']['amountsMatch']);
            $this->assertTrue($collectionTotalsByName['user_payments_archive_2024']['hasNegativeAmount']);
            $this->assertSame(2, $collectionTotalsByName['balance']['sourceRecordCount']);
            $this->assertSame(2, $collectionTotalsByName['balance']['stagedRecordCount']);
            $this->assertSame('3300.00', $collectionTotalsByName['balance']['sourceTotalAmount']);
            $this->assertSame('3300.00', $collectionTotalsByName['balance']['totalAmount']);
            $this->assertTrue($collectionTotalsByName['balance']['amountsMatch']);
            $this->assertSame(4, $collectionTotalsByName['user_balance']['sourceRecordCount']);
            $this->assertSame(4, $collectionTotalsByName['user_balance']['stagedRecordCount']);
            $this->assertSame('6300.00', $collectionTotalsByName['user_balance']['sourceTotalAmount']);
            $this->assertSame('6300.00', $collectionTotalsByName['user_balance']['totalAmount']);
            $this->assertTrue($collectionTotalsByName['user_balance']['amountsMatch']);

            $statusTotalsByKey = [];
            foreach ($props['stagingCompleteness']['controlTotalsByStatus'] as $row) {
                $statusTotalsByKey[$row['collection'].'::'.($row['recordedStatus'] ?? 'NULL')] = $row;
            }

            $this->assertSame(4, $statusTotalsByKey['user_payments::PAID']['sourceRecordCount']);
            $this->assertSame(4, $statusTotalsByKey['user_payments::PAID']['recordCount']);
            $this->assertSame('10000.00', $statusTotalsByKey['user_payments::PAID']['sourceTotalAmount']);
            $this->assertSame('10000.00', $statusTotalsByKey['user_payments::PAID']['totalAmount']);
            $this->assertTrue($statusTotalsByKey['user_payments::PAID']['amountsMatch']);
            $this->assertSame('2200.00', $statusTotalsByKey['user_payments::PENDING']['sourceTotalAmount']);
            $this->assertSame('2200.00', $statusTotalsByKey['user_payments::PENDING']['totalAmount']);
            $this->assertTrue($statusTotalsByKey['user_payments::PENDING']['amountsMatch']);
            $this->assertSame('2500.00', $statusTotalsByKey['user_payments::SUBMITTED']['sourceTotalAmount']);
            $this->assertSame('2500.00', $statusTotalsByKey['user_payments::SUBMITTED']['totalAmount']);
            $this->assertTrue($statusTotalsByKey['user_payments::SUBMITTED']['amountsMatch']);
            $this->assertSame('-250.50', $statusTotalsByKey['user_payments_archive_2024::PAID']['sourceTotalAmount']);
            $this->assertSame('-250.50', $statusTotalsByKey['user_payments_archive_2024::PAID']['totalAmount']);
            $this->assertTrue($statusTotalsByKey['user_payments_archive_2024::PAID']['amountsMatch']);
            $this->assertTrue($statusTotalsByKey['user_payments_archive_2024::PAID']['isNegative']);
            $this->assertSame('0.00', $statusTotalsByKey['user_payments_archive_2024::APPROVED']['sourceTotalAmount']);
            $this->assertSame('0.00', $statusTotalsByKey['user_payments_archive_2024::APPROVED']['totalAmount']);
            $this->assertTrue($statusTotalsByKey['user_payments_archive_2024::APPROVED']['amountsMatch']);
            $this->assertSame('1800.00', $statusTotalsByKey['user_payments_archive_2024::VERIFIED']['sourceTotalAmount']);
            $this->assertSame('1800.00', $statusTotalsByKey['user_payments_archive_2024::VERIFIED']['totalAmount']);
            $this->assertTrue($statusTotalsByKey['user_payments_archive_2024::VERIFIED']['amountsMatch']);

            $blockerCodes = array_column($props['productionMigrationReadiness']['blockingReasons'], 'code');
            $this->assertContains('synthetic_dataset', $blockerCodes);
            $this->assertContains('conversion_not_executed', $blockerCodes);
            $this->assertContains('undispositioned_open_discrepancies', $blockerCodes);
            $this->assertContains('missing_chronology_evidence', $blockerCodes);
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
            'source_control_totals' => [
                [
                    'collection' => 'user_balance',
                    'recordedStatus' => 'ACTIVE',
                    'recordCount' => 1,
                    'totalAmount' => '1500.00',
                ],
                [
                    'collection' => 'user_payments',
                    'recordedStatus' => 'ACTIVE',
                    'recordCount' => 2,
                    'totalAmount' => '3700.00',
                ],
                [
                    'collection' => 'users',
                    'recordedStatus' => 'ACTIVE',
                    'recordCount' => 1,
                    'totalAmount' => null,
                ],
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
            'source_control_totals' => [
                [
                    'collection' => 'users',
                    'recordedStatus' => 'ACTIVE',
                    'recordCount' => 1,
                    'totalAmount' => null,
                ],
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

    public function test_mutated_staged_amount_with_matching_row_counts_marks_staging_incomplete_and_blocks_readiness(): void
    {
        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $batch = LegacyImportBatch::query()->sole();

        $mutatedRecord = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPayments)
            ->where('legacy_source_record_ref', '5001')
            ->sole();

        $mutatedRecord->update([
            'recorded_amount' => Money::fromDecimalString('2400.00'),
        ]);

        $viewer = User::factory()->create();
        $viewer->grantPermission(Permission::ViewMigrationReconciliation);

        $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/'.$batch->id)
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                $props = $page->toArray()['props'];

                $this->assertFalse($props['stagingCompleteness']['isComplete']);
                $this->assertFalse($props['stagingCompleteness']['allMonetaryTotalsMatch']);
                $this->assertStringNotContainsString('100%', $props['stagingCompleteness']['summaryLabel']);
                $this->assertStringContainsString('monetary control mismatch', strtolower($props['stagingCompleteness']['summaryLabel']));

                $collectionTotalsByName = [];
                foreach ($props['stagingCompleteness']['collectionTotals'] as $row) {
                    $collectionTotalsByName[$row['collection']] = $row;
                }

                $this->assertSame(
                    $collectionTotalsByName['user_payments']['sourceRecordCount'],
                    $collectionTotalsByName['user_payments']['stagedRecordCount'],
                );
                $this->assertFalse($collectionTotalsByName['user_payments']['amountsMatch']);
                $this->assertSame('14700.00', $collectionTotalsByName['user_payments']['sourceTotalAmount']);
                $this->assertSame('14600.00', $collectionTotalsByName['user_payments']['totalAmount']);
                $this->assertTrue($collectionTotalsByName['payments']['amountsMatch']);

                $statusTotalsByKey = [];
                foreach ($props['stagingCompleteness']['controlTotalsByStatus'] as $row) {
                    $statusTotalsByKey[$row['collection'].'::'.($row['recordedStatus'] ?? 'NULL')] = $row;
                }

                $this->assertFalse($statusTotalsByKey['user_payments::PAID']['amountsMatch']);
                $this->assertSame('10000.00', $statusTotalsByKey['user_payments::PAID']['sourceTotalAmount']);
                $this->assertSame('9900.00', $statusTotalsByKey['user_payments::PAID']['totalAmount']);
                $this->assertTrue($statusTotalsByKey['user_payments::PENDING']['amountsMatch']);

                $stagingBlocker = null;
                foreach ($props['productionMigrationReadiness']['blockingReasons'] as $reason) {
                    if ($reason['code'] === 'staging_incomplete') {
                        $stagingBlocker = $reason;
                        break;
                    }
                }

                $this->assertNotNull($stagingBlocker);
                $this->assertStringContainsString('monetary', strtolower($stagingBlocker['detail']));
            });
    }

    public function test_missing_source_control_group_and_unpopulated_source_control_totals_on_monetary_batch_flag_mismatch(): void
    {
        $batch = LegacyImportBatch::factory()->create([
            'dataset_id' => 'synthetic-missing-source-group',
            'is_synthetic' => true,
            'status' => LegacyImportBatchStatus::Staged,
            'source_record_count' => 1,
            'staged_record_count' => 1,
            'converted_record_count' => 0,
            'source_collection_counts' => [
                'user_payments' => 1,
            ],
            'source_control_totals' => [
                [
                    'collection' => 'user_payments',
                    'recordedStatus' => 'PAID',
                    'recordCount' => 1,
                    'totalAmount' => '2500.00',
                ],
            ],
        ]);

        LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::UserPayments,
            'legacy_source_record_ref' => '5001',
            'recorded_status' => 'PENDING',
            'recorded_amount' => Money::fromDecimalString('2500.00'),
        ]);

        $viewer = User::factory()->create();
        $viewer->grantPermission(Permission::ViewMigrationReconciliation);

        $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/'.$batch->id)
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                $props = $page->toArray()['props'];

                $this->assertFalse($props['stagingCompleteness']['isComplete']);
                $this->assertFalse($props['stagingCompleteness']['allMonetaryTotalsMatch']);

                $statusTotalsByKey = [];
                foreach ($props['stagingCompleteness']['controlTotalsByStatus'] as $row) {
                    $statusTotalsByKey[$row['collection'].'::'.($row['recordedStatus'] ?? 'NULL')] = $row;
                }

                $this->assertArrayHasKey('user_payments::PAID', $statusTotalsByKey);
                $this->assertSame(1, $statusTotalsByKey['user_payments::PAID']['sourceRecordCount']);
                $this->assertSame(0, $statusTotalsByKey['user_payments::PAID']['recordCount']);
                $this->assertSame('2500.00', $statusTotalsByKey['user_payments::PAID']['sourceTotalAmount']);
                $this->assertNull($statusTotalsByKey['user_payments::PAID']['totalAmount']);
                $this->assertFalse($statusTotalsByKey['user_payments::PAID']['amountsMatch']);

                $this->assertArrayHasKey('user_payments::PENDING', $statusTotalsByKey);
                $this->assertSame(0, $statusTotalsByKey['user_payments::PENDING']['sourceRecordCount']);
                $this->assertSame(1, $statusTotalsByKey['user_payments::PENDING']['recordCount']);
                $this->assertNull($statusTotalsByKey['user_payments::PENDING']['sourceTotalAmount']);
                $this->assertSame('2500.00', $statusTotalsByKey['user_payments::PENDING']['totalAmount']);
                $this->assertFalse($statusTotalsByKey['user_payments::PENDING']['amountsMatch']);
            });

        $emptySourceTotalsBatch = LegacyImportBatch::factory()->create([
            'dataset_id' => 'synthetic-empty-source-control-totals',
            'is_synthetic' => true,
            'status' => LegacyImportBatchStatus::Staged,
            'source_record_count' => 1,
            'staged_record_count' => 1,
            'converted_record_count' => 0,
            'source_collection_counts' => [
                'user_payments' => 1,
            ],
            'source_control_totals' => [],
        ]);

        LegacyStagedRecord::factory()->create([
            'batch_id' => $emptySourceTotalsBatch->id,
            'legacy_source_dataset' => $emptySourceTotalsBatch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::UserPayments,
            'legacy_source_record_ref' => '5099',
            'recorded_status' => 'PAID',
            'recorded_amount' => Money::fromDecimalString('1000.00'),
        ]);

        $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/'.$emptySourceTotalsBatch->id)
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                $props = $page->toArray()['props'];

                $this->assertFalse($props['stagingCompleteness']['isComplete']);
                $this->assertFalse($props['stagingCompleteness']['allMonetaryTotalsMatch']);
            });
    }

    public function test_aggregate_control_totals_use_arbitrary_precision_decimals_without_numeric_12_2_ceiling(): void
    {
        $batch = LegacyImportBatch::factory()->create([
            'dataset_id' => 'synthetic-arbitrary-precision-totals',
            'is_synthetic' => true,
            'status' => LegacyImportBatchStatus::Staged,
            'source_record_count' => 2,
            'staged_record_count' => 2,
            'converted_record_count' => 0,
            'source_collection_counts' => [
                'user_payments' => 2,
            ],
            'source_control_totals' => [
                [
                    'collection' => 'user_payments',
                    'recordedStatus' => 'PAID',
                    'recordCount' => 2,
                    'totalAmount' => '19999999999.98',
                ],
            ],
        ]);

        LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::UserPayments,
            'legacy_source_record_ref' => '9001',
            'recorded_status' => 'PAID',
            'recorded_amount' => Money::fromDecimalString('9999999999.99'),
        ]);

        LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::UserPayments,
            'legacy_source_record_ref' => '9002',
            'recorded_status' => 'PAID',
            'recorded_amount' => Money::fromDecimalString('9999999999.99'),
        ]);

        $viewer = User::factory()->create();
        $viewer->grantPermission(Permission::ViewMigrationReconciliation);

        $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/'.$batch->id)
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                $props = $page->toArray()['props'];

                $this->assertTrue($props['stagingCompleteness']['isComplete']);
                $this->assertTrue($props['stagingCompleteness']['allMonetaryTotalsMatch']);
                $this->assertSame('19999999999.98', $props['stagingCompleteness']['collectionTotals'][0]['sourceTotalAmount']);
                $this->assertSame('19999999999.98', $props['stagingCompleteness']['collectionTotals'][0]['totalAmount']);
                $this->assertTrue($props['stagingCompleteness']['collectionTotals'][0]['amountsMatch']);
                $this->assertSame('19999999999.98', $props['conversionCompleteness']['unconvertedAmount']);
            });
    }

    public function test_disposition_alone_never_counts_as_converted_target_and_reconciles_mapped_unresolved_preserved_missing_and_excluded_inventory(): void
    {
        $batch = LegacyImportBatch::factory()->create([
            'dataset_id' => 'synthetic-inventory-reconciliation',
            'is_synthetic' => true,
            'status' => LegacyImportBatchStatus::Staged,
            'source_record_count' => 7,
            'staged_record_count' => 6,
            'converted_record_count' => 1,
            'source_collection_counts' => [
                'users' => 2,
                'user_payments' => 3,
                'user_balance' => 1,
                'payments_archive_2024' => 1,
            ],
            'source_control_totals' => [
                [
                    'collection' => 'payments_archive_2024',
                    'recordedStatus' => 'ARCHIVED',
                    'recordCount' => 1,
                    'totalAmount' => '-100.00',
                ],
                [
                    'collection' => 'user_balance',
                    'recordedStatus' => 'UNPAID',
                    'recordCount' => 1,
                    'totalAmount' => '1500.00',
                ],
                [
                    'collection' => 'user_payments',
                    'recordedStatus' => 'PAID',
                    'recordCount' => 3,
                    'totalAmount' => '6000.00',
                ],
                [
                    'collection' => 'users',
                    'recordedStatus' => 'ACTIVE',
                    'recordCount' => 2,
                    'totalAmount' => null,
                ],
            ],
        ]);

        LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::Users,
            'legacy_source_record_ref' => '101',
            'recorded_status' => 'ACTIVE',
            'recorded_amount' => null,
        ]);

        $resolvedDiscrepancyUser = LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::Users,
            'legacy_source_record_ref' => '102',
            'recorded_status' => 'ACTIVE',
            'recorded_amount' => null,
        ]);

        LegacyReconciliationDiscrepancy::factory()->create([
            'batch_id' => $batch->id,
            'staged_record_id' => $resolvedDiscrepancyUser->id,
            'legacy_source_collection' => LegacySourceCollection::Users,
            'legacy_source_record_ref' => '102',
            'discrepancy_code' => LegacyDiscrepancyCode::SentinelZeroDate,
            'classification' => LegacyDiscrepancyClassification::SourceGap,
            'disposition_status' => LegacyDiscrepancyDispositionStatus::Resolved,
        ]);

        $paymentMapped = LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::UserPayments,
            'legacy_source_record_ref' => '5001',
            'recorded_status' => 'PAID',
            'recorded_amount' => Money::fromDecimalString('2000.00'),
        ]);

        $paymentTampered = LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::UserPayments,
            'legacy_source_record_ref' => '5002',
            'recorded_status' => 'PAID',
            'recorded_amount' => Money::fromDecimalString('2000.00'),
            'conversion_state' => LegacyConversionState::Converted,
            'converted_target_type' => 'payment_submission',
            'converted_target_id' => 999999,
        ]);

        $excludedArchive = LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::PaymentsArchive2024,
            'legacy_source_record_ref' => '9001',
            'recorded_status' => 'ARCHIVED',
            'recorded_amount' => Money::fromDecimalString('-100.00'),
        ]);

        LegacyReconciliationDiscrepancy::factory()->create([
            'batch_id' => $batch->id,
            'staged_record_id' => $excludedArchive->id,
            'legacy_source_collection' => LegacySourceCollection::PaymentsArchive2024,
            'legacy_source_record_ref' => '9001',
            'discrepancy_code' => LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount,
            'classification' => LegacyDiscrepancyClassification::SourceGap,
            'disposition_status' => LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded,
        ]);

        $openBalance = LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::UserBalance,
            'legacy_source_record_ref' => '8001',
            'recorded_status' => 'UNPAID',
            'recorded_amount' => Money::fromDecimalString('1500.00'),
        ]);

        LegacyReconciliationDiscrepancy::factory()->create([
            'batch_id' => $batch->id,
            'staged_record_id' => $openBalance->id,
            'legacy_source_collection' => LegacySourceCollection::UserBalance,
            'legacy_source_record_ref' => '8001',
            'discrepancy_code' => LegacyDiscrepancyCode::MissingAssignmentTimestamp,
            'classification' => LegacyDiscrepancyClassification::Unclassified,
            'disposition_status' => LegacyDiscrepancyDispositionStatus::Open,
        ]);

        $member = Member::factory()->create([
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::Users->value,
            'legacy_source_record_ref' => '101',
        ]);

        $submitter = User::factory()->create();
        PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $submitter->id,
            'submitted_amount' => Money::fromDecimalString('2000.00'),
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::UserPayments->value,
            'legacy_source_record_ref' => $paymentMapped->legacy_source_record_ref,
        ]);

        $viewer = User::factory()->create();
        $viewer->grantPermission(Permission::ViewMigrationReconciliation);

        $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/'.$batch->id)
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($paymentTampered): void {
                $props = $page->toArray()['props'];

                $this->assertSame(6, $props['conversionCompleteness']['stagedCount']);
                $this->assertSame(4, $props['conversionCompleteness']['resolvedCount']);
                $this->assertSame(2, $props['conversionCompleteness']['operationalCount']);
                $this->assertSame(2, $props['conversionCompleteness']['convertedCount']);
                $this->assertSame(2, $props['conversionCompleteness']['dispositionOnlyNotConvertedCount']);
                $this->assertTrue($props['conversionCompleteness']['hasProvenanceMismatch']);
                $this->assertSame(1, $props['conversionCompleteness']['operationalProvenance']['membersCount']);
                $this->assertSame(1, $props['conversionCompleteness']['operationalProvenance']['paymentSubmissionsCount']);
                $this->assertSame(2, $props['conversionCompleteness']['operationalProvenance']['totalMatchedOperationalRows']);

                $this->assertSame(8, $props['sourceInventory']['expectedCollectionCount']);
                $this->assertSame(4, $props['sourceInventory']['presentCollectionCount']);
                $this->assertSame(
                    ['member_category', 'payments', 'user_payments_archive_2024', 'balance'],
                    $props['sourceInventory']['missingCollections'],
                );

                $totals = $props['sourceInventory']['totals'];
                $this->assertSame(7, $totals['sourceCount']);
                $this->assertSame(6, $totals['stagedCount']);
                $this->assertSame(4, $totals['resolvedCount']);
                $this->assertSame(2, $totals['operationalCount']);
                $this->assertSame(2, $totals['mappedCount']);
                $this->assertSame(2, $totals['unresolvedCount']);
                $this->assertSame(1, $totals['preservedCount']);
                $this->assertSame(1, $totals['missingCount']);
                $this->assertSame(1, $totals['explicitlyExcludedCount']);
                $this->assertSame(
                    7,
                    $totals['mappedCount']
                        + $totals['unresolvedCount']
                        + $totals['preservedCount']
                        + $totals['missingCount']
                        + $totals['explicitlyExcludedCount'],
                );

                $byCollection = [];
                foreach ($props['sourceInventory']['collections'] as $row) {
                    $byCollection[$row['collection']] = $row;
                }

                $this->assertSame(2, $byCollection['users']['stagedCount']);
                $this->assertSame(2, $byCollection['users']['resolvedCount']);
                $this->assertSame(1, $byCollection['users']['operationalCount']);
                $this->assertSame(1, $byCollection['users']['mappedCount']);
                $this->assertSame(1, $byCollection['users']['preservedCount']);

                $this->assertSame(3, $byCollection['user_payments']['sourceCount']);
                $this->assertSame(2, $byCollection['user_payments']['stagedCount']);
                $this->assertSame(1, $byCollection['user_payments']['mappedCount']);
                $this->assertSame(1, $byCollection['user_payments']['unresolvedCount']);
                $this->assertSame(1, $byCollection['user_payments']['missingCount']);
                $this->assertNotNull($paymentTampered->id);

                $this->assertSame(1, $byCollection['payments_archive_2024']['explicitlyExcludedCount']);
                $this->assertSame(0, $byCollection['payments_archive_2024']['operationalCount']);

                $this->assertSame(1, $byCollection['user_balance']['unresolvedCount']);
                $this->assertSame(0, $byCollection['user_balance']['resolvedCount']);
                $this->assertSame(0, $byCollection['user_balance']['operationalCount']);

                $this->assertSame('missing_from_source', $byCollection['member_category']['coverageStatus']);
                $this->assertSame(1, $props['productionMigrationReadiness']['discrepancySummary']['explicitlyExcluded']);
                $this->assertSame('not_ready', $props['productionMigrationReadiness']['status']);
            });
    }

    public function test_dashboard_exposes_missing_chronology_for_payment_only_sentinels_staff_dates_and_balances_with_zero_fabricated_months(): void
    {
        $batch = LegacyImportBatch::factory()->create([
            'dataset_id' => 'synthetic-dashboard-chronology',
            'is_synthetic' => true,
            'status' => LegacyImportBatchStatus::Staged,
            'source_record_count' => 4,
            'staged_record_count' => 4,
            'converted_record_count' => 0,
            'source_collection_counts' => [
                'payments' => 1,
                'user_payments' => 1,
                'user_payments_archive_2024' => 1,
                'user_balance' => 1,
            ],
            'source_control_totals' => [
                [
                    'collection' => 'payments',
                    'recordedStatus' => 'ACTIVE',
                    'recordCount' => 1,
                    'totalAmount' => '2500.00',
                ],
                [
                    'collection' => 'user_balance',
                    'recordedStatus' => 'PAID',
                    'recordCount' => 1,
                    'totalAmount' => '1200.00',
                ],
                [
                    'collection' => 'user_payments',
                    'recordedStatus' => 'PAID',
                    'recordCount' => 1,
                    'totalAmount' => '2500.00',
                ],
                [
                    'collection' => 'user_payments_archive_2024',
                    'recordedStatus' => 'VERIFIED',
                    'recordCount' => 1,
                    'totalAmount' => '1800.00',
                ],
            ],
        ]);

        LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::Payments,
            'legacy_source_record_ref' => '1001',
            'recorded_status' => 'ACTIVE',
            'recorded_amount' => Money::fromDecimalString('2500.00'),
            'raw_payload' => [
                'id' => 1001,
                'title' => 'FY 2025-2026 Annual Dues',
                'is_bundled' => false,
                'components' => [['type' => 'pma_dues', 'amount' => '2500.00']],
            ],
        ]);

        LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::UserPayments,
            'legacy_source_record_ref' => '5001',
            'recorded_status' => 'PAID',
            'recorded_amount' => Money::fromDecimalString('2500.00'),
            'raw_payload' => [
                'id' => 5001,
                'user_id' => 1,
                'payment_id' => 1001,
                'paid_at' => '2025-07-10',
                'approved_at' => '2025-07-11 08:00:00',
                'proof_binary_present' => true,
            ],
        ]);

        LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::UserPaymentsArchive2024,
            'legacy_source_record_ref' => '5002',
            'recorded_status' => 'VERIFIED',
            'recorded_amount' => Money::fromDecimalString('1800.00'),
            'raw_payload' => [
                'id' => 5002,
                'user_id' => 1,
                'submitted_at' => '0000-00-00 00:00:00',
                'paid_at' => '0000-00-00',
                'approved_at' => '0000-00-00',
                'assigned_at' => '0000-00-00',
                'proof_binary_present' => true,
            ],
        ]);

        LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::UserBalance,
            'legacy_source_record_ref' => '8001',
            'recorded_status' => 'PAID',
            'recorded_amount' => Money::fromDecimalString('1200.00'),
            'raw_payload' => [
                'id' => 8001,
                'user_id' => 1,
                'period_start' => '2023-06-01',
                'period_end' => '2024-05-31',
                'encoded_at' => '2024-06-15 09:00:00',
                'proof_file' => 'synthetic/bal-8001.png',
                'proof_binary_present' => true,
            ],
        ]);

        $viewer = User::factory()->create();
        $viewer->grantPermission(Permission::ViewMigrationReconciliation);

        $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/'.$batch->id)
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                $props = $page->toArray()['props'];
                $summary = $props['chronologySummary'];

                $this->assertTrue($summary['noFabricatedMonths']);
                $this->assertSame(0, $summary['fabricatedMonthsCount']);
                $this->assertSame(3, $summary['totals']['inspectedRowsCount']);
                $this->assertSame(3, $summary['totals']['rowsWithMissingChronologyCount']);
                $this->assertSame(1, $summary['totals']['transferPresentCount']);
                $this->assertSame(1, $summary['totals']['transferMissingCount']);
                $this->assertSame(1, $summary['totals']['transferSentinelCount']);
                $this->assertSame(0, $summary['totals']['submissionPresentCount']);
                $this->assertSame(2, $summary['totals']['submissionMissingCount']);
                $this->assertSame(1, $summary['totals']['submissionSentinelCount']);
                $this->assertSame(1, $summary['totals']['submissionPaymentOnlyCount']);
                $this->assertSame(1, $summary['totals']['submissionStaffDateOnlyCount']);
                $this->assertSame(1, $summary['totals']['approvalPresentCount']);
                $this->assertSame(1, $summary['totals']['approvalMissingCount']);
                $this->assertSame(1, $summary['totals']['approvalSentinelCount']);
                $this->assertSame(0, $summary['totals']['assignmentPresentCount']);
                $this->assertSame(2, $summary['totals']['assignmentMissingCount']);
                $this->assertSame(1, $summary['totals']['assignmentSentinelCount']);
                $this->assertSame(2, $summary['totals']['coveragePresentCount']);
                $this->assertSame(1, $summary['totals']['coverageMissingCount']);
            });
    }

    public function test_dashboard_surfaces_conversion_runs_linked_member_targets_and_keeps_production_readiness_not_ready_after_synthetic_member_conversion(): void
    {
        $operator = User::factory()->create(['email' => 'operator.dashboard@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);
        $operator->grantPermission(Permission::BrowseRoster);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $this->artisan('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-DASH-01',
        ])->assertSuccessful();

        $this->actingAs($operator)
            ->get('/staff/migration/reconciliation/'.$batch->id)
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                $page
                    ->component('staff/migration/reconciliation/show')
                    ->where('canBrowseRoster', true)
                    ->where('conversionCompleteness.isStageOnly', false)
                    ->where('conversionCompleteness.hasProvenanceMismatch', false)
                    ->where('conversionCompleteness.convertedCount', 3)
                    ->where('conversionCompleteness.operationalProvenance.membersCount', 3)
                    ->where('productionMigrationReadiness.status', 'not_ready')
                    ->where('productionMigrationReadiness.isSynthetic', true)
                    ->where('conversionRuns.totalRunCount', 1)
                    ->where('conversionRuns.latestRunStatus', 'completed')
                    ->where('conversionRuns.runs.0.scope', 'members')
                    ->where('conversionRuns.runs.0.mappingVersion', 'members-v1')
                    ->where('conversionRuns.runs.0.authorizationReference', 'SYN-H2-DASH-01')
                    ->where('conversionRuns.runs.0.convertedUnitsCount', 3)
                    ->where('conversionRuns.runs.0.heldUnitsCount', 6)
                    ->has('conversionRuns.runs.0.units', 9);

                $props = $page->toArray()['props'];
                $blockerCodes = array_column($props['productionMigrationReadiness']['blockingReasons'], 'code');
                $this->assertContains('synthetic_dataset', $blockerCodes);
                $this->assertContains('external_gates_unsigned', $blockerCodes);
                $this->assertContains('conversion_incomplete', $blockerCodes);
            });
    }
}
