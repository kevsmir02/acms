<?php

namespace Tests\Feature;

use App\Actions\LegacyStaging\ConvertLegacyMembers;
use App\Actions\LegacyStaging\ConvertLegacyObligations;
use App\Actions\LegacyStaging\ConvertLegacyPayments;
use App\Actions\LegacyStaging\RecordLegacyDiscrepancyDisposition;
use App\Actions\LegacyStaging\StageLegacyDataset;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacySourceCollection;
use App\Enums\MemberStanding;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Models\ConfirmedPayment;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\PaymentSubmission;
use App\Models\User;
use App\Support\MigrationRehearsal\CompleteManifestReconciliationBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ParityHistoricalConversionContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_matrix_h1_to_h9_source_shaped_legacy_schema_converts_faithfully_through_operational_reads_and_reconciliation(): void
    {
        $fixturePath = base_path('database/fixtures/legacy/synthetic-legacy-source-shaped-v1.json');

        $stageResult = app(StageLegacyDataset::class)->execute(
            syntheticFlag: true,
            manifestPath: $fixturePath,
            expectedDatasetId: 'synthetic-legacy-source-shaped-v1',
        );

        $batch = $stageResult->batch;
        $this->assertInstanceOf(LegacyImportBatch::class, $batch);
        $this->assertSame(17, $batch->staged_record_count);

        $stagedBalance1 = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::UserBalance)
            ->where('legacy_source_record_ref', '1')
            ->sole();
        $this->assertSame('4200.00', $stagedBalance1->recorded_amount?->toDecimalString());

        $stagedArchiveNegative = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPaymentsArchive2024)
            ->where('legacy_source_record_ref', '2')
            ->sole();
        $this->assertSame('-1500.00', $stagedArchiveNegative->recorded_amount?->toDecimalString());

        $discrepancyCodesByKey = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->get()
            ->groupBy(static fn (LegacyReconciliationDiscrepancy $item): string => $item->legacy_source_collection->value.'::'.($item->legacy_source_record_ref ?? '*'))
            ->map(static fn ($items): array => $items->pluck('discrepancy_code')->map->value->all());

        $this->assertContains(
            LegacyDiscrepancyCode::MissingProofBinary->value,
            $discrepancyCodesByKey->get('user_payments::1', []),
        );
        $this->assertContains(
            LegacyDiscrepancyCode::MissingProofBinary->value,
            $discrepancyCodesByKey->get('user_payments::2', []),
        );
        $this->assertContains(
            LegacyDiscrepancyCode::PrefilledPendingAmount->value,
            $discrepancyCodesByKey->get('user_payments::3', []),
        );
        $this->assertContains(
            LegacyDiscrepancyCode::OrphanMemberReference->value,
            $discrepancyCodesByKey->get('user_payments::4', []),
        );
        $this->assertContains(
            LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount->value,
            $discrepancyCodesByKey->get('user_payments_archive_2024::2', []),
        );

        $dispositionUser = User::factory()->create([
            'email' => 'parity-operator@synthetic.acms.test',
            'member_id' => null,
            'activated_at' => CarbonImmutable::now('UTC'),
        ]);
        $dispositionUser->grantPermission(Permission::ViewMigrationReconciliation);
        $dispositionUser->grantPermission(Permission::RecordMigrationDispositions);
        $dispositionUser->grantPermission(Permission::BrowseRoster);
        $dispositionUser->grantPermission(Permission::VerifyPayments);

        $memberConversion = app(ConvertLegacyMembers::class)->execute(
            syntheticFlag: true,
            batchId: $batch->id,
            operatorIdentifier: $dispositionUser->email,
            authorizationReference: 'PARITY-H2-MEMBERS',
        );

        $this->assertSame(2, $memberConversion->run->converted_units_count);
        $this->assertSame(1, $memberConversion->run->held_units_count);
        $this->assertSame(0, $memberConversion->run->failed_units_count);

        $this->assertNull(
            Member::query()
                ->where('legacy_source_dataset', 'synthetic-legacy-source-shaped-v1')
                ->where('legacy_source_record_ref', '1')
                ->first(),
        );

        $elena = Member::query()
            ->where('legacy_source_dataset', 'synthetic-legacy-source-shaped-v1')
            ->where('legacy_source_collection', LegacySourceCollection::Users->value)
            ->where('legacy_source_record_ref', '501')
            ->sole();

        $this->assertSame('1981-04-19', $elena->birth_date?->toDateString());
        $this->assertSame('2028-04-19', $elena->licence_expiry_date?->toDateString());
        $this->assertSame('+63-917-555-0501', $elena->phone);
        $this->assertSame(MemberStanding::Active, $elena->standing);
        $this->assertSame('Regular', $elena->historical_classification);

        $emeritusClassification = MembershipClassification::query()
            ->where('legacy_source_dataset', 'synthetic-legacy-source-shaped-v1')
            ->where('legacy_source_collection', LegacySourceCollection::MemberCategory->value)
            ->where('legacy_source_record_ref', '5')
            ->sole();
        $this->assertSame('Emeritus', $emeritusClassification->name);
        $this->assertSame('2021-02-20 09:00:00', $emeritusClassification->legacy_source_created_at);
        $this->assertSame('2023-08-11 16:10:00', $emeritusClassification->legacy_source_updated_at);

        $convertibleDiscrepancies = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->whereIn('discrepancy_code', [
                LegacyDiscrepancyCode::BalancePeriodBoundaryConflict,
                LegacyDiscrepancyCode::MissingProofBinary,
            ])
            ->whereNotIn('legacy_source_record_ref', ['4'])
            ->get();

        foreach ($convertibleDiscrepancies as $discrepancy) {
            app(RecordLegacyDiscrepancyDisposition::class)->execute(
                actor: $dispositionUser,
                discrepancy: $discrepancy,
                classification: LegacyDiscrepancyClassification::SourceGap,
                dispositionStatus: LegacyDiscrepancyDispositionStatus::AcceptedSourceGap,
                rationale: 'Synthetic source-shaped parity rehearsal disposition.',
                externalAuthorityReference: 'PARITY-H5-H9-DISP',
            );
        }

        $obligationConversion = app(ConvertLegacyObligations::class)->execute(
            syntheticFlag: true,
            batchId: $batch->id,
            operatorIdentifier: 'parity-operator@synthetic.acms.test',
            authorizationReference: 'PARITY-H3-H5-OBLIGATIONS',
        );

        $this->assertSame(0, $obligationConversion->run->failed_units_count);

        $currentFeeObligation = Obligation::query()
            ->where('legacy_source_dataset', 'synthetic-legacy-source-shaped-v1')
            ->where('legacy_source_collection', LegacySourceCollection::UserPayments->value)
            ->where('legacy_source_record_ref', '1')
            ->sole();
        $archiveFeeObligation = Obligation::query()
            ->where('legacy_source_dataset', 'synthetic-legacy-source-shaped-v1')
            ->where('legacy_source_collection', LegacySourceCollection::UserPaymentsArchive2024->value)
            ->where('legacy_source_record_ref', '1')
            ->sole();

        $this->assertNotSame($currentFeeObligation->id, $archiveFeeObligation->id);
        $this->assertSame('2500.00', $currentFeeObligation->amount_owed->toDecimalString());
        $this->assertSame('2000.00', $archiveFeeObligation->amount_owed->toDecimalString());
        $this->assertTrue($currentFeeObligation->assigned_date_unknown);
        $this->assertNull($currentFeeObligation->assigned_at);

        $balanceObligation1 = Obligation::query()
            ->where('legacy_source_dataset', 'synthetic-legacy-source-shaped-v1')
            ->where('legacy_source_collection', LegacySourceCollection::UserBalance->value)
            ->where('legacy_source_record_ref', '1')
            ->sole();
        $balanceObligation2 = Obligation::query()
            ->where('legacy_source_dataset', 'synthetic-legacy-source-shaped-v1')
            ->where('legacy_source_collection', LegacySourceCollection::UserBalance->value)
            ->where('legacy_source_record_ref', '2')
            ->sole();
        $balanceObligation3 = Obligation::query()
            ->where('legacy_source_dataset', 'synthetic-legacy-source-shaped-v1')
            ->where('legacy_source_collection', LegacySourceCollection::UserBalance->value)
            ->where('legacy_source_record_ref', '3')
            ->sole();

        $this->assertSame('4200.00', $balanceObligation1->amount_owed->toDecimalString());
        $this->assertSame('3100.00', $balanceObligation2->amount_owed->toDecimalString());
        $this->assertSame('1800.00', $balanceObligation3->amount_owed->toDecimalString());

        $paymentConversion = app(ConvertLegacyPayments::class)->execute(
            syntheticFlag: true,
            batchId: $batch->id,
            operatorIdentifier: 'parity-operator@synthetic.acms.test',
            authorizationReference: 'PARITY-H6-H9-PAYMENTS',
        );

        $this->assertSame(0, $paymentConversion->run->failed_units_count);

        $awaitingFeeSubmission = PaymentSubmission::query()
            ->with('attempts')
            ->where('legacy_source_dataset', 'synthetic-legacy-source-shaped-v1')
            ->where('legacy_source_collection', LegacySourceCollection::UserPayments->value)
            ->where('legacy_source_record_ref', '1')
            ->sole();
        $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $awaitingFeeSubmission->status);
        $this->assertSame('2500.00', $awaitingFeeSubmission->submitted_amount->toDecimalString());
        $this->assertNull($awaitingFeeSubmission->transfer_date);
        $awaitingFeeAttempt = $awaitingFeeSubmission->attempts->sole();
        $this->assertTrue($awaitingFeeAttempt->submitted_date_unknown);
        $this->assertNull($awaitingFeeAttempt->submitted_at);
        $this->assertNull($awaitingFeeAttempt->transfer_date);
        $this->assertTrue($awaitingFeeAttempt->proof_file_missing);
        $this->assertStringContainsString('uploads/source_fee_awaiting_1.jpg', (string) $awaitingFeeAttempt->decision_notes);
        $this->assertStringContainsString('2026-03-10', (string) $awaitingFeeAttempt->decision_notes);

        $awaitingBalanceSubmission = PaymentSubmission::query()
            ->with('attempts')
            ->where('legacy_source_dataset', 'synthetic-legacy-source-shaped-v1')
            ->where('legacy_source_collection', LegacySourceCollection::UserBalance->value)
            ->where('legacy_source_record_ref', '3')
            ->sole();
        $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $awaitingBalanceSubmission->status);
        $this->assertSame('1800.00', $awaitingBalanceSubmission->submitted_amount->toDecimalString());
        $this->assertStringContainsString('uploads/balance_awaiting_3.jpg', (string) $awaitingBalanceSubmission->attempts->sole()->decision_notes);

        $confirmedBalancePayment = ConfirmedPayment::query()
            ->where('legacy_source_dataset', 'synthetic-legacy-source-shaped-v1')
            ->where('legacy_source_collection', LegacySourceCollection::UserBalance->value)
            ->where('legacy_source_record_ref', '1')
            ->sole();
        $this->assertSame('4200.00', $confirmedBalancePayment->confirmed_amount->toDecimalString());
        $this->assertTrue($confirmedBalancePayment->approval_date_unknown);
        $this->assertNull($confirmedBalancePayment->approved_at);

        $this->assertNull(
            PaymentSubmission::query()
                ->where('legacy_source_dataset', 'synthetic-legacy-source-shaped-v1')
                ->where('legacy_source_collection', LegacySourceCollection::UserBalance->value)
                ->where('legacy_source_record_ref', '2')
                ->first(),
        );
        $this->assertNull(
            ConfirmedPayment::query()
                ->where('legacy_source_dataset', 'synthetic-legacy-source-shaped-v1')
                ->where('legacy_source_collection', LegacySourceCollection::UserPayments->value)
                ->where('legacy_source_record_ref', '3')
                ->first(),
        );
        $this->assertNull(
            PaymentSubmission::query()
                ->where('legacy_source_dataset', 'synthetic-legacy-source-shaped-v1')
                ->where('legacy_source_collection', LegacySourceCollection::UserPaymentsArchive2024->value)
                ->where('legacy_source_record_ref', '2')
                ->first(),
        );

        $verificationQueueProps = $this->actingAs($dispositionUser)
            ->get(route('staff.finance.verifications.index'))
            ->assertOk()
            ->viewData('page')['props'];
        $queueSubmissionIds = array_column($verificationQueueProps['submissions'], 'id');
        $this->assertContains((string) $awaitingFeeSubmission->id, $queueSubmissionIds);
        $this->assertContains((string) $awaitingBalanceSubmission->id, $queueSubmissionIds);

        $memberDetailProps = $this->actingAs($dispositionUser)
            ->get(route('staff.members.show', ['member' => $elena->id]))
            ->assertOk()
            ->viewData('page')['props'];
        $this->assertSame('1981-04-19', $memberDetailProps['member']['birthDate']);
        $this->assertSame('2028-04-19', $memberDetailProps['member']['licenceExpiryDate']);
        $this->assertSame('+63-917-555-0501', $memberDetailProps['member']['phone']);

        $reconciliation = app(CompleteManifestReconciliationBuilder::class)->build(
            connectionName: config('database.default'),
            batch: $batch,
            historicalCogsDatasetId: 'synthetic-historical-cogs-none',
        );
        $this->assertSame(0, $reconciliation['unaccountedCount']);
        $this->assertSame(17, $reconciliation['sourceTotalCount']);
    }
}
