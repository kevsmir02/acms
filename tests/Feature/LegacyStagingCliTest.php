<?php

namespace Tests\Feature;

use App\Actions\LegacyStaging\StageLegacyDataset;
use App\Enums\LegacyConversionState;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacyImportBatchStatus;
use App\Enums\LegacySourceCollection;
use App\Models\BalanceDefinition;
use App\Models\ConfirmedPayment;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentSubmission;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class LegacyStagingCliTest extends TestCase
{
    use RefreshDatabase;

    public function test_stages_all_synthetic_collections_verbatim_with_exact_amounts_zero_operational_writes_and_credential_redaction(): void
    {
        $existingMember = Member::factory()->create();
        $existingUser = User::factory()->create(['member_id' => $existingMember->id]);
        $existingClassification = MembershipClassification::factory()->create();
        $existingFiscalYear = FiscalYear::factory()->create();
        $existingFeeSchedule = FeeSchedule::factory()->create(['fiscal_year_id' => $existingFiscalYear->id]);
        $existingBalanceDef = BalanceDefinition::factory()->create();
        $existingObligation = Obligation::factory()->create([
            'member_id' => $existingMember->id,
            'fiscal_year_id' => $existingFiscalYear->id,
            'fee_schedule_id' => $existingFeeSchedule->id,
        ]);

        $operationalCountsBefore = [
            'members' => Member::query()->count(),
            'users' => User::query()->count(),
            'membership_classifications' => MembershipClassification::query()->count(),
            'fiscal_years' => FiscalYear::query()->count(),
            'fee_schedules' => FeeSchedule::query()->count(),
            'balance_definitions' => BalanceDefinition::query()->count(),
            'obligations' => Obligation::query()->count(),
            'payment_submissions' => PaymentSubmission::query()->count(),
            'confirmed_payments' => ConfirmedPayment::query()->count(),
            'payment_allocations' => PaymentAllocation::query()->count(),
        ];

        $capturedLogs = [];
        Log::listen(static function (object $messageLogged) use (&$capturedLogs): void {
            $capturedLogs[] = json_encode($messageLogged, JSON_THROW_ON_ERROR);
        });

        $manifestPath = database_path('fixtures/legacy/synthetic-legacy-v1.json');
        $expectedSha256 = hash_file('sha256', $manifestPath);
        $this->assertIsString($expectedSha256);

        $exitCode = Artisan::call('acms:stage-legacy-dataset', [
            'manifest' => $manifestPath,
            '--dataset' => 'synthetic-legacy-rehearsal-v1',
            '--synthetic' => true,
        ]);
        $cliOutput = Artisan::output();

        $this->assertSame(0, $exitCode, $cliOutput);

        $batch = LegacyImportBatch::query()->sole();
        $this->assertSame('synthetic-legacy-rehearsal-v1', $batch->dataset_id);
        $this->assertSame($expectedSha256, $batch->source_sha256);
        $this->assertTrue($batch->is_synthetic);
        $this->assertSame(LegacyImportBatchStatus::Staged, $batch->status);
        $this->assertNotNull($batch->staged_at);
        $this->assertSame(35, $batch->source_record_count);
        $this->assertSame(35, $batch->staged_record_count);
        $this->assertSame(0, $batch->converted_record_count);
        $this->assertSame([
            'balance' => 2,
            'member_category' => 4,
            'payments' => 3,
            'payments_archive_2024' => 4,
            'user_balance' => 4,
            'user_payments' => 6,
            'user_payments_archive_2024' => 3,
            'users' => 9,
        ], $batch->source_collection_counts);
        $this->assertSame([
            [
                'collection' => 'balance',
                'recordedStatus' => 'ACTIVE',
                'recordCount' => 2,
                'totalAmount' => '3300.00',
            ],
            [
                'collection' => 'member_category',
                'recordedStatus' => 'ACTIVE',
                'recordCount' => 4,
                'totalAmount' => null,
            ],
            [
                'collection' => 'payments',
                'recordedStatus' => 'ACTIVE',
                'recordCount' => 3,
                'totalAmount' => '7200.00',
            ],
            [
                'collection' => 'payments_archive_2024',
                'recordedStatus' => 'ARCHIVED',
                'recordCount' => 3,
                'totalAmount' => '1650.00',
            ],
            [
                'collection' => 'payments_archive_2024',
                'recordedStatus' => 'DELETED',
                'recordCount' => 1,
                'totalAmount' => '1800.00',
            ],
            [
                'collection' => 'user_balance',
                'recordedStatus' => 'PAID',
                'recordCount' => 1,
                'totalAmount' => '1500.00',
            ],
            [
                'collection' => 'user_balance',
                'recordedStatus' => 'UNPAID',
                'recordCount' => 2,
                'totalAmount' => '3300.00',
            ],
            [
                'collection' => 'user_balance',
                'recordedStatus' => 'VERIFIED',
                'recordCount' => 1,
                'totalAmount' => '1500.00',
            ],
            [
                'collection' => 'user_payments',
                'recordedStatus' => 'PAID',
                'recordCount' => 4,
                'totalAmount' => '10000.00',
            ],
            [
                'collection' => 'user_payments',
                'recordedStatus' => 'PENDING',
                'recordCount' => 1,
                'totalAmount' => '2200.00',
            ],
            [
                'collection' => 'user_payments',
                'recordedStatus' => 'SUBMITTED',
                'recordCount' => 1,
                'totalAmount' => '2500.00',
            ],
            [
                'collection' => 'user_payments_archive_2024',
                'recordedStatus' => 'APPROVED',
                'recordCount' => 1,
                'totalAmount' => '0.00',
            ],
            [
                'collection' => 'user_payments_archive_2024',
                'recordedStatus' => 'PAID',
                'recordCount' => 1,
                'totalAmount' => '-250.50',
            ],
            [
                'collection' => 'user_payments_archive_2024',
                'recordedStatus' => 'VERIFIED',
                'recordCount' => 1,
                'totalAmount' => '1800.00',
            ],
            [
                'collection' => 'users',
                'recordedStatus' => 'ACTIVE',
                'recordCount' => 8,
                'totalAmount' => null,
            ],
            [
                'collection' => 'users',
                'recordedStatus' => 'INACTIVE',
                'recordCount' => 1,
                'totalAmount' => null,
            ],
        ], $batch->source_control_totals);
        $this->assertSame(35, LegacyStagedRecord::query()->where('batch_id', $batch->id)->count());

        $this->assertSame(4, LegacyStagedRecord::query()->where('batch_id', $batch->id)->where('legacy_source_collection', LegacySourceCollection::MemberCategory)->count());
        $this->assertSame(9, LegacyStagedRecord::query()->where('batch_id', $batch->id)->where('legacy_source_collection', LegacySourceCollection::Users)->count());
        $this->assertSame(3, LegacyStagedRecord::query()->where('batch_id', $batch->id)->where('legacy_source_collection', LegacySourceCollection::Payments)->count());
        $this->assertSame(4, LegacyStagedRecord::query()->where('batch_id', $batch->id)->where('legacy_source_collection', LegacySourceCollection::PaymentsArchive2024)->count());
        $this->assertSame(6, LegacyStagedRecord::query()->where('batch_id', $batch->id)->where('legacy_source_collection', LegacySourceCollection::UserPayments)->count());
        $this->assertSame(3, LegacyStagedRecord::query()->where('batch_id', $batch->id)->where('legacy_source_collection', LegacySourceCollection::UserPaymentsArchive2024)->count());
        $this->assertSame(2, LegacyStagedRecord::query()->where('batch_id', $batch->id)->where('legacy_source_collection', LegacySourceCollection::Balance)->count());
        $this->assertSame(4, LegacyStagedRecord::query()->where('batch_id', $batch->id)->where('legacy_source_collection', LegacySourceCollection::UserBalance)->count());

        $currentPayment1001 = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::Payments)
            ->where('legacy_source_record_ref', '1001')
            ->sole();
        $archivePayment1001 = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::PaymentsArchive2024)
            ->where('legacy_source_record_ref', '1001')
            ->sole();
        $this->assertSame('2500.00', $currentPayment1001->recorded_amount?->toDecimalString());
        $this->assertSame('2000.00', $archivePayment1001->recorded_amount?->toDecimalString());

        $archiveNegativePayment = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::PaymentsArchive2024)
            ->where('legacy_source_record_ref', '1004')
            ->sole();
        $this->assertSame('-350.00', $archiveNegativePayment->recorded_amount?->toDecimalString());

        $archiveNegativeUserPayment = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPaymentsArchive2024)
            ->where('legacy_source_record_ref', '5001')
            ->sole();
        $this->assertSame('-250.50', $archiveNegativeUserPayment->recorded_amount?->toDecimalString());

        $archiveZeroUserPayment = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPaymentsArchive2024)
            ->where('legacy_source_record_ref', '5002')
            ->sole();
        $this->assertSame('0.00', $archiveZeroUserPayment->recorded_amount?->toDecimalString());
        $this->assertSame('0000-00-00', $archiveZeroUserPayment->raw_payload['paid_at'] ?? null);

        $prefilledPending = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPayments)
            ->where('legacy_source_record_ref', '5002')
            ->sole();
        $this->assertSame('PENDING', $prefilledPending->recorded_status);
        $this->assertSame('2200.00', $prefilledPending->recorded_amount?->toDecimalString());

        $sentinelUser = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::Users)
            ->where('legacy_source_record_ref', '102')
            ->sole();
        $this->assertSame('0000-00-00', $sentinelUser->raw_payload['date_of_birth'] ?? null);

        $bundledFee = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::Payments)
            ->where('legacy_source_record_ref', '1002')
            ->sole();
        $this->assertNull($bundledFee->raw_payload['components'] ?? null);

        $operationalCountsAfter = [
            'members' => Member::query()->count(),
            'users' => User::query()->count(),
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
        $this->assertNotNull($existingUser->fresh());
        $this->assertNotNull($existingClassification->fresh());
        $this->assertNotNull($existingBalanceDef->fresh());
        $this->assertNotNull($existingObligation->fresh());

        $this->assertStringContainsString('Staging completeness: 35 / 35', $cliOutput);
        $this->assertStringContainsString('Converted: 0 / 35 (Stage-only — no operational conversion executed)', $cliOutput);
        $this->assertStringContainsString('Production migration readiness: not_ready', $cliOutput);
        $this->assertStringContainsString($expectedSha256, $cliOutput);
        $this->assertStringContainsString('-250.50', $cliOutput);

        $forbiddenSecrets = [
            'SYNTHETIC_LEGACY_SECRET_ALPHA_DO_NOT_LEAK',
            'SYNTHETIC_TOKEN_ALPHA_DO_NOT_LEAK',
            'SYNTHETIC_LEGACY_SECRET_BETA_DO_NOT_LEAK',
            'SYNTHETIC_HASH_GAMMA_DO_NOT_LEAK',
        ];

        $serializedStagedPayloads = json_encode(
            LegacyStagedRecord::query()->where('batch_id', $batch->id)->pluck('raw_payload')->all(),
            JSON_THROW_ON_ERROR,
        );
        $serializedDiscrepancies = json_encode(
            LegacyReconciliationDiscrepancy::query()->where('batch_id', $batch->id)->get(['summary', 'details'])->toArray(),
            JSON_THROW_ON_ERROR,
        );
        $serializedLogs = implode("\n", $capturedLogs);

        foreach ($forbiddenSecrets as $secret) {
            $this->assertStringNotContainsString($secret, $serializedStagedPayloads);
            $this->assertStringNotContainsString($secret, $serializedDiscrepancies);
            $this->assertStringNotContainsString($secret, $cliOutput);
            $this->assertStringNotContainsString($secret, $serializedLogs);
        }

        $this->assertStringNotContainsString('syn_alpha_101', $cliOutput);
        $this->assertStringNotContainsString('SYN-PMA-0101', $cliOutput);
        $this->assertStringNotContainsString('syn_alpha_101', $serializedLogs);
    }

    public function test_detects_all_audited_identity_and_finance_anomalies_and_populates_identity_candidates(): void
    {
        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $batch = LegacyImportBatch::query()->sole();
        $discrepancies = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->get();

        $byCode = static fn (LegacyDiscrepancyCode $code): array => $discrepancies
            ->where('discrepancy_code', $code)
            ->map(static fn (LegacyReconciliationDiscrepancy $item): string => $item->legacy_source_collection->value.':'.($item->legacy_source_record_ref ?? 'NULL'))
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['users:102', 'users:103'], $byCode(LegacyDiscrepancyCode::DuplicateUsername));
        $this->assertSame(['users:104', 'users:105'], $byCode(LegacyDiscrepancyCode::DuplicatePmaNumber));
        $this->assertSame(['user_payments_archive_2024:5002', 'users:102'], $byCode(LegacyDiscrepancyCode::SentinelZeroDate));
        $this->assertSame(['member_category:3', 'member_category:4', 'users:103'], $byCode(LegacyDiscrepancyCode::CompositeLegacyCategory));
        $this->assertSame(
            ['users:102', 'users:103', 'users:104', 'users:105', 'users:108', 'users:109'],
            $byCode(LegacyDiscrepancyCode::AmbiguousIdentityCandidate),
        );
        $this->assertSame(
            ['payments_archive_2024:NULL', 'user_payments_archive_2024:NULL'],
            $byCode(LegacyDiscrepancyCode::ArchiveIdNamespaceCollision),
        );
        $this->assertSame(['user_payments:5002'], $byCode(LegacyDiscrepancyCode::PrefilledPendingAmount));
        $this->assertSame(
            [
                'payments_archive_2024:1003',
                'payments_archive_2024:1004',
                'user_payments_archive_2024:5001',
                'user_payments_archive_2024:5002',
            ],
            $byCode(LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount),
        );
        $this->assertSame(
            ['user_balance:8002', 'user_payments:5004', 'user_payments_archive_2024:5002'],
            $byCode(LegacyDiscrepancyCode::OrphanMemberReference),
        );
        $this->assertSame(
            ['user_payments:5003', 'user_payments_archive_2024:5002'],
            $byCode(LegacyDiscrepancyCode::MissingProofBinary),
        );
        $this->assertSame(
            ['user_payments:5003', 'user_payments_archive_2024:5002'],
            $byCode(LegacyDiscrepancyCode::MissingApprovalTimestamp),
        );
        $this->assertSame(
            ['payments:1002', 'payments_archive_2024:1001'],
            $byCode(LegacyDiscrepancyCode::BundledFeeWithoutComponents),
        );
        $this->assertSame(
            ['balance:7002', 'user_balance:8002'],
            $byCode(LegacyDiscrepancyCode::BalancePeriodBoundaryConflict),
        );
        $this->assertSame(
            ['user_payments:5005', 'user_payments_archive_2024:5007'],
            $byCode(LegacyDiscrepancyCode::CrossMemberProofReferenceReuse),
        );
        $this->assertSame(
            ['payments_archive_2024:1006', 'user_payments_archive_2024:5007'],
            $byCode(LegacyDiscrepancyCode::DeletedArchiveDefinitionWithAssignments),
        );
        $this->assertSame(
            ['user_balance:8003', 'user_balance:8004'],
            $byCode(LegacyDiscrepancyCode::RepeatedVerifiedBalancePair),
        );
        $this->assertSame(
            ['user_payments:5005', 'user_payments:5006'],
            $byCode(LegacyDiscrepancyCode::CrossDefinitionAnnualOverlap),
        );
        $this->assertSame(
            ['user_payments:5006', 'user_payments_archive_2024:5002'],
            $byCode(LegacyDiscrepancyCode::MissingSubmissionTimestamp),
        );

        $this->assertCount(18, LegacyDiscrepancyCode::cases());

        foreach (LegacyDiscrepancyCode::cases() as $code) {
            $this->assertNotEmpty($byCode($code), sprintf('Expected discrepancy code "%s" to be detected.', $code->value));
        }

        $proofReuse = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->where('discrepancy_code', LegacyDiscrepancyCode::CrossMemberProofReferenceReuse)
            ->where('legacy_source_collection', LegacySourceCollection::UserPayments)
            ->where('legacy_source_record_ref', '5005')
            ->sole();
        $this->assertSame('shared-slip-2025.png', $proofReuse->details['normalized_proof_basename'] ?? null);
        $this->assertSame(2, $proofReuse->details['distinct_member_count'] ?? null);
        $this->assertFalse($proofReuse->details['ownership_inferred'] ?? true);
        $this->assertFalse($proofReuse->details['shared_transfer_inferred'] ?? true);
        $conflictingProofRefs = $proofReuse->details['conflicting_references'] ?? null;
        $this->assertIsArray($conflictingProofRefs);
        $this->assertCount(1, $conflictingProofRefs);
        $this->assertSame('user_payments_archive_2024', $conflictingProofRefs[0]['collection'] ?? null);
        $this->assertSame('5007', $conflictingProofRefs[0]['record_ref'] ?? null);
        $this->assertSame('106', $conflictingProofRefs[0]['user_id'] ?? null);

        $deletedArchiveDef = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->where('discrepancy_code', LegacyDiscrepancyCode::DeletedArchiveDefinitionWithAssignments)
            ->where('legacy_source_collection', LegacySourceCollection::PaymentsArchive2024)
            ->where('legacy_source_record_ref', '1006')
            ->sole();
        $this->assertSame(['5007'], $deletedArchiveDef->details['retained_assignment_refs'] ?? null);
        $this->assertSame(1, $deletedArchiveDef->details['retained_assignment_count'] ?? null);

        $deletedArchiveChild = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->where('discrepancy_code', LegacyDiscrepancyCode::DeletedArchiveDefinitionWithAssignments)
            ->where('legacy_source_collection', LegacySourceCollection::UserPaymentsArchive2024)
            ->where('legacy_source_record_ref', '5007')
            ->sole();
        $this->assertSame('1006', $deletedArchiveChild->details['deleted_definition_ref'] ?? null);
        $this->assertSame('payments_archive_2024', $deletedArchiveChild->details['definition_collection'] ?? null);
        $this->assertFalse($deletedArchiveChild->details['settlement_inferred'] ?? true);

        $repeatedBalance = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->where('discrepancy_code', LegacyDiscrepancyCode::RepeatedVerifiedBalancePair)
            ->where('legacy_source_record_ref', '8003')
            ->sole();
        $this->assertSame('101', $repeatedBalance->details['user_id'] ?? null);
        $this->assertSame('7001', $repeatedBalance->details['balance_id'] ?? null);
        $this->assertSame(['8004'], $repeatedBalance->details['conflicting_record_refs'] ?? null);
        $this->assertSame(2, $repeatedBalance->details['pair_count'] ?? null);
        $this->assertFalse($repeatedBalance->details['duplicate_intent_inferred'] ?? true);

        $annualOverlap = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->where('discrepancy_code', LegacyDiscrepancyCode::CrossDefinitionAnnualOverlap)
            ->where('legacy_source_record_ref', '5005')
            ->sole();
        $this->assertSame('2025-2026', $annualOverlap->details['fiscal_year_label'] ?? null);
        $this->assertSame('1001', $annualOverlap->details['payment_id'] ?? null);
        $this->assertSame(['1005'], $annualOverlap->details['overlapping_payment_ids'] ?? null);
        $this->assertSame(['5006'], $annualOverlap->details['conflicting_record_refs'] ?? null);
        $this->assertFalse($annualOverlap->details['duplicate_intent_inferred'] ?? true);

        $missingSubmission = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->where('discrepancy_code', LegacyDiscrepancyCode::MissingSubmissionTimestamp)
            ->where('legacy_source_collection', LegacySourceCollection::UserPayments)
            ->where('legacy_source_record_ref', '5006')
            ->sole();
        $this->assertSame('SUBMITTED', $missingSubmission->details['recorded_status'] ?? null);
        $this->assertArrayHasKey('raw_submitted_at', $missingSubmission->details);
        $this->assertNull($missingSubmission->details['raw_submitted_at']);
        $this->assertArrayHasKey('raw_paid_at', $missingSubmission->details);
        $this->assertNull($missingSubmission->details['raw_paid_at']);
        $this->assertFalse($missingSubmission->details['chronology_inferred'] ?? true);

        $candidates = LegacyIdentityCandidate::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->orderBy('legacy_source_record_ref')
            ->get();

        $this->assertSame(['102', '103', '104', '105', '108', '109'], $candidates->pluck('legacy_source_record_ref')->all());

        foreach ($candidates as $candidate) {
            $this->assertNull($candidate->resolved_member_id);
        }

        $cleanUser = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::Users)
            ->where('legacy_source_record_ref', '101')
            ->sole();
        $this->assertSame(LegacyConversionState::Unconverted, $cleanUser->conversion_state);

        $cleanBlankPmaUser = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::Users)
            ->where('legacy_source_record_ref', '106')
            ->sole();
        $this->assertSame(LegacyConversionState::Unconverted, $cleanBlankPmaUser->conversion_state);

        $blockedOrphan = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPayments)
            ->where('legacy_source_record_ref', '5004')
            ->sole();
        $this->assertSame(LegacyConversionState::BlockedByDiscrepancy, $blockedOrphan->conversion_state);

        $this->assertSame(
            0,
            LegacyStagedRecord::query()
                ->where('batch_id', $batch->id)
                ->where('conversion_state', LegacyConversionState::Converted)
                ->count(),
        );
    }

    public function test_rerunning_staging_is_idempotent_without_duplicating_discrepancies_or_destroying_prior_dispositions(): void
    {
        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $batch = LegacyImportBatch::query()->sole();
        $initialStagedCount = LegacyStagedRecord::query()->count();
        $initialDiscrepancyCount = LegacyReconciliationDiscrepancy::query()->count();
        $initialCandidateCount = LegacyIdentityCandidate::query()->count();

        $recordDiscrepancy = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->where('discrepancy_code', LegacyDiscrepancyCode::SentinelZeroDate)
            ->where('legacy_source_record_ref', '102')
            ->sole();
        $recordDiscrepancy->update([
            'classification' => LegacyDiscrepancyClassification::SourceGap,
            'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap,
        ]);

        $nullableRefDiscrepancy = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->where('discrepancy_code', LegacyDiscrepancyCode::ArchiveIdNamespaceCollision)
            ->where('legacy_source_collection', LegacySourceCollection::PaymentsArchive2024)
            ->whereNull('legacy_source_record_ref')
            ->sole();
        $nullableRefDiscrepancy->update([
            'classification' => LegacyDiscrepancyClassification::SourceGap,
            'disposition_status' => LegacyDiscrepancyDispositionStatus::RequiresExternalAdjudication,
        ]);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $this->assertSame(1, LegacyImportBatch::query()->count());
        $this->assertSame($initialStagedCount, LegacyStagedRecord::query()->count());
        $this->assertSame($initialDiscrepancyCount, LegacyReconciliationDiscrepancy::query()->count());
        $this->assertSame($initialCandidateCount, LegacyIdentityCandidate::query()->count());

        $recordDiscrepancyAfter = $recordDiscrepancy->fresh();
        $this->assertNotNull($recordDiscrepancyAfter);
        $this->assertSame(LegacyDiscrepancyClassification::SourceGap, $recordDiscrepancyAfter->classification);
        $this->assertSame(LegacyDiscrepancyDispositionStatus::AcceptedSourceGap, $recordDiscrepancyAfter->disposition_status);

        $nullableRefAfter = $nullableRefDiscrepancy->fresh();
        $this->assertNotNull($nullableRefAfter);
        $this->assertSame(LegacyDiscrepancyClassification::SourceGap, $nullableRefAfter->classification);
        $this->assertSame(LegacyDiscrepancyDispositionStatus::RequiresExternalAdjudication, $nullableRefAfter->disposition_status);
    }

    public function test_staging_writes_exclusively_to_guarded_explicit_connection_and_never_touches_default_connection(): void
    {
        config()->set('database.connections.unapproved_default', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        $originalDefault = DB::getDefaultConnection();
        $executedConnections = [];

        DB::listen(static function (QueryExecuted $query) use (&$executedConnections): void {
            $executedConnections[] = $query->connectionName;
        });

        try {
            DB::setDefaultConnection('unapproved_default');

            $action = app(StageLegacyDataset::class);
            $result = $action->execute(
                syntheticFlag: true,
                connection: 'pgsql',
            );

            $this->assertSame(35, $result->batch->staged_record_count);
            $this->assertSame(0, $result->convertedRecordCount);
            $this->assertNotEmpty($executedConnections);
            $this->assertSame(['pgsql'], array_values(array_unique($executedConnections)));
        } finally {
            DB::setDefaultConnection($originalDefault);
            DB::purge('unapproved_default');
        }
    }
}
