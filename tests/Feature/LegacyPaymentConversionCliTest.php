<?php

namespace Tests\Feature;

use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyConversionUnitStatus;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacySourceCollection;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Models\ConfirmedPayment;
use App\Models\ConfirmedPaymentTransfer;
use App\Models\ConfirmedPaymentTransferAllocation;
use App\Models\LegacyConversionRun;
use App\Models\LegacyConversionUnit;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class LegacyPaymentConversionCliTest extends TestCase
{
    use RefreshDatabase;

    public function test_converts_supported_payment_history_from_synthetic_fixture_holds_unresolved_exceptions_and_replays_idempotently(): void
    {
        $operator = User::factory()->create(['email' => 'operator.h4@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $batch = LegacyImportBatch::query()->sole();

        $this->artisan('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-PRE-H4-01',
        ])->assertSuccessful();

        $this->artisan('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H3-PRE-H4-01',
        ])->assertSuccessful();

        $exitCode = Artisan::call('acms:convert-legacy-payments', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H4-AUTH-2026-01',
            '--mapping-version' => 'payments-v1',
            '--expected-sha256' => $batch->source_sha256,
        ]);
        $cliOutput = Artisan::output();

        $this->assertSame(0, $exitCode, $cliOutput);

        $run = LegacyConversionRun::query()
            ->where('conversion_scope', LegacyConversionScope::Payments)
            ->sole();

        $this->assertSame($batch->id, $run->batch_id);
        $this->assertSame(LegacyConversionScope::Payments, $run->conversion_scope);
        $this->assertSame('payments-v1', $run->mapping_version);
        $this->assertTrue($run->is_synthetic);
        $this->assertSame(LegacyConversionRunStatus::Completed, $run->status);
        $this->assertSame(13, $run->total_units_count);
        $this->assertSame(1, $run->converted_units_count);
        $this->assertSame(0, $run->reused_units_count);
        $this->assertSame(12, $run->held_units_count);
        $this->assertSame(0, $run->excluded_units_count);
        $this->assertSame(0, $run->failed_units_count);

        $this->assertSame(1, PaymentSubmission::query()->count());
        $this->assertSame(1, PaymentReviewAttempt::query()->count());
        $this->assertSame(1, ConfirmedPayment::query()->count());
        $this->assertSame(1, PaymentAllocation::query()->count());
        $this->assertSame(1, ConfirmedPaymentTransfer::query()->count());
        $this->assertSame(1, ConfirmedPaymentTransferAllocation::query()->count());

        $alpha = Member::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_record_ref', '101')
            ->sole();

        $obligation5001 = Obligation::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPayments->value)
            ->where('legacy_source_record_ref', '5001')
            ->sole();

        $submission = PaymentSubmission::query()->sole();
        $attempt = PaymentReviewAttempt::query()->sole();
        $confirmedPayment = ConfirmedPayment::query()->sole();
        $allocation = PaymentAllocation::query()->sole();

        $this->assertSame($alpha->id, $submission->member_id);
        $this->assertSame(PaymentSubmissionStatus::Confirmed, $submission->status);
        $this->assertSame('2500.00', $submission->submitted_amount->toDecimalString());
        $this->assertSame('2025-07-10', $submission->transfer_date?->toDateString());
        $this->assertSame($batch->dataset_id, $submission->legacy_source_dataset);
        $this->assertSame(LegacySourceCollection::UserPayments->value, $submission->legacy_source_collection);
        $this->assertSame('5001', $submission->legacy_source_record_ref);

        $this->assertSame($submission->id, $attempt->payment_submission_id);
        $this->assertSame(1, $attempt->attempt_number);
        $this->assertNull($attempt->previous_attempt_id);
        $this->assertTrue($attempt->is_current);
        $this->assertSame('2025-07-10', $attempt->transfer_date?->toDateString());
        $this->assertNull($attempt->submitted_at);
        $this->assertTrue($attempt->submitted_date_unknown);
        $this->assertTrue($attempt->proof_file_missing);
        $this->assertSame(PaymentReviewDecision::Approved, $attempt->decision);
        $this->assertSame('2025-07-11T01:00:00+00:00', $attempt->decided_at?->utc()->toIso8601String());

        $this->assertSame($submission->id, $confirmedPayment->payment_submission_id);
        $this->assertSame($attempt->id, $confirmedPayment->payment_review_attempt_id);
        $this->assertSame($alpha->id, $confirmedPayment->member_id);
        $this->assertSame('2500.00', $confirmedPayment->confirmed_amount->toDecimalString());
        $this->assertSame('2025-07-11T01:00:00+00:00', $confirmedPayment->approved_at?->utc()->toIso8601String());
        $this->assertFalse($confirmedPayment->approval_date_unknown);

        $this->assertSame($confirmedPayment->id, $allocation->confirmed_payment_id);
        $this->assertSame($obligation5001->id, $allocation->obligation_id);
        $this->assertSame('2500.00', $allocation->allocated_amount->toDecimalString());

        $unitsByKey = LegacyConversionUnit::query()
            ->where('conversion_run_id', $run->id)
            ->get()
            ->keyBy('unit_key');

        $this->assertSame(LegacyConversionUnitStatus::Converted, $unitsByKey['user_payments::5001']->status);
        $this->assertSame('confirmed_payment', $unitsByKey['user_payments::5001']->converted_target_type);
        $this->assertSame($confirmedPayment->id, $unitsByKey['user_payments::5001']->converted_target_id);

        $this->assertSame(LegacyConversionUnitStatus::Held, $unitsByKey['user_payments::5002']->status);
        $this->assertSame('unproven_pending_amount', $unitsByKey['user_payments::5002']->hold_or_failure_code);

        $this->assertSame(LegacyConversionUnitStatus::Held, $unitsByKey['user_payments::5003']->status);
        $this->assertSame('missing_proof_binary', $unitsByKey['user_payments::5003']->hold_or_failure_code);

        $this->assertSame(LegacyConversionUnitStatus::Held, $unitsByKey['user_payments::5004']->status);
        $this->assertSame('orphan_member_reference', $unitsByKey['user_payments::5004']->hold_or_failure_code);

        $this->assertSame(LegacyConversionUnitStatus::Held, $unitsByKey['user_payments_archive_2024::5001']->status);
        $this->assertSame('unresolved_signed_payment_exception', $unitsByKey['user_payments_archive_2024::5001']->hold_or_failure_code);

        $this->assertSame(LegacyConversionUnitStatus::Held, $unitsByKey['user_balance::8001']->status);
        $this->assertSame('no_payment_evidence', $unitsByKey['user_balance::8001']->hold_or_failure_code);

        $replayExit = Artisan::call('acms:convert-legacy-payments', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H4-AUTH-2026-02',
        ]);
        $this->assertSame(0, $replayExit, Artisan::output());

        $replayRun = LegacyConversionRun::query()
            ->where('conversion_scope', LegacyConversionScope::Payments)
            ->orderByDesc('id')
            ->firstOrFail();

        $this->assertSame(0, $replayRun->converted_units_count);
        $this->assertSame(1, $replayRun->reused_units_count);
        $this->assertSame(12, $replayRun->held_units_count);
        $this->assertSame(1, PaymentSubmission::query()->count());
        $this->assertSame(1, PaymentReviewAttempt::query()->count());
        $this->assertSame(1, ConfirmedPayment::query()->count());
        $this->assertSame(1, PaymentAllocation::query()->count());

        $obligationsReplayExit = Artisan::call('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H3-REPLAY-POST-H4',
        ]);
        $this->assertSame(0, $obligationsReplayExit, Artisan::output());
    }

    public function test_converts_replacement_attempt_chain_awaiting_review_declined_and_partial_evidence_without_inventing_attempts_or_forcing_unmatched_money(): void
    {
        $operator = User::factory()->create(['email' => 'operator.h4.chain@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $sha1 = str_repeat('a', 64);
        $sha2 = str_repeat('b', 64);
        $sha3 = str_repeat('c', 64);

        $manifest = [
            'dataset_id' => 'synthetic-h4-chain-v1',
            'source_label' => 'Synthetic H4 Replacement Chain & Partial Evidence Fixture',
            'is_synthetic' => true,
            'collections' => [
                'member_category' => [
                    ['id' => 1, 'name' => 'Regular Member', 'status' => 'ACTIVE'],
                ],
                'users' => [
                    [
                        'id' => 201,
                        'username' => 'syn_chain_201',
                        'first_name' => 'Sample',
                        'middle_name' => 'C',
                        'last_name' => 'Chain',
                        'pma_number' => 'SYN-PMA-0201',
                        'prc_number' => 'SYN-PRC-0201',
                        'member_category_id' => 1,
                        'category_name' => 'Regular Member',
                        'date_of_birth' => '1982-03-14',
                        'status' => 'ACTIVE',
                    ],
                ],
                'payments' => [
                    ['id' => 2001, 'title' => 'FY 2025-2026 Regular Dues', 'amount' => '2500.00', 'status' => 'ACTIVE', 'is_bundled' => true],
                    ['id' => 2002, 'title' => 'FY 2024-2025 Regular Dues', 'amount' => '2200.00', 'status' => 'ACTIVE', 'is_bundled' => true],
                    ['id' => 2003, 'title' => 'FY 2023-2024 Regular Dues', 'amount' => '2000.00', 'status' => 'ACTIVE', 'is_bundled' => true],
                    ['id' => 2004, 'title' => 'FY 2022-2023 Regular Dues', 'amount' => '1800.00', 'status' => 'ACTIVE', 'is_bundled' => true],
                    ['id' => 2005, 'title' => 'FY 2021-2022 Shortfall Case', 'amount' => '2500.00', 'status' => 'ACTIVE', 'is_bundled' => true],
                    ['id' => 2006, 'title' => 'FY 2020-2021 Excess Case', 'amount' => '2500.00', 'status' => 'ACTIVE', 'is_bundled' => true],
                    ['id' => 2007, 'title' => 'FY 2019-2020 Excluded Case', 'amount' => '1900.00', 'status' => 'ACTIVE', 'is_bundled' => true],
                ],
                'payments_archive_2024' => [],
                'user_payments' => [
                    [
                        'id' => 7001,
                        'user_id' => 201,
                        'payment_id' => 2001,
                        'amount_due' => '2500.00',
                        'amount_paid' => '2500.00',
                        'status' => 'PAID',
                        'proof_file' => 'synthetic/proofs/7001-attempt2.png',
                        'proof_binary_present' => true,
                        'transfer_date' => '2025-07-10',
                        'submitted_at' => '2025-07-10 11:00:00',
                        'approved_at' => '2025-07-11 14:00:00',
                        'review_attempts' => [
                            [
                                'attempt_number' => 1,
                                'submitted_amount' => '2500.00',
                                'transfer_date' => '2025-07-08',
                                'submitted_at' => '2025-07-08 09:00:00',
                                'submitted_by_role' => 'member',
                                'proof_file' => 'synthetic/proofs/7001-attempt1.png',
                                'proof_binary_present' => true,
                                'proof_disk' => 'payment_proofs',
                                'proof_storage_key' => 'legacy/7001-attempt1.png',
                                'proof_mime_type' => 'image/png',
                                'proof_size_bytes' => 1024,
                                'proof_sha256' => $sha1,
                                'decision' => 'declined',
                                'decided_at' => '2025-07-09 10:00:00',
                                'decline_reason' => 'unreadable_or_wrong_proof',
                                'decision_notes' => 'Blurry slip in attempt 1',
                            ],
                            [
                                'attempt_number' => 2,
                                'submitted_amount' => '2500.00',
                                'transfer_date' => '2025-07-10',
                                'submitted_at' => '2025-07-10 11:00:00',
                                'submitted_by_role' => 'member',
                                'proof_file' => 'synthetic/proofs/7001-attempt2.png',
                                'proof_binary_present' => true,
                                'proof_disk' => 'payment_proofs',
                                'proof_storage_key' => 'legacy/7001-attempt2.png',
                                'proof_mime_type' => 'image/png',
                                'proof_size_bytes' => 2048,
                                'proof_sha256' => $sha2,
                                'decision' => 'approved',
                                'decided_at' => '2025-07-11 14:00:00',
                                'decision_notes' => 'Clear replacement deposit slip verified',
                            ],
                        ],
                    ],
                    [
                        'id' => 7002,
                        'user_id' => 201,
                        'payment_id' => 2002,
                        'amount_due' => '2200.00',
                        'amount_paid' => '2200.00',
                        'status' => 'SUBMITTED',
                        'proof_file' => 'synthetic/proofs/7002.png',
                        'proof_binary_present' => true,
                        'proof_disk' => 'payment_proofs',
                        'proof_storage_key' => 'legacy/7002.png',
                        'proof_mime_type' => 'image/png',
                        'proof_size_bytes' => 1536,
                        'proof_sha256' => $sha3,
                        'transfer_date' => '2025-08-05',
                        'submitted_at' => null,
                        'submission_date_unknown' => true,
                        'approved_at' => null,
                    ],
                    [
                        'id' => 7003,
                        'user_id' => 201,
                        'payment_id' => 2003,
                        'amount_due' => '2000.00',
                        'amount_paid' => '1800.00',
                        'status' => 'DECLINED',
                        'proof_file' => 'synthetic/proofs/7003.png',
                        'proof_binary_present' => true,
                        'submitted_at' => '2025-07-15 10:00:00',
                        'decided_at' => '2025-07-16 11:00:00',
                        'decline_reason' => 'insufficient_amount',
                        'decision_notes' => 'Short transfer amount',
                    ],
                    [
                        'id' => 7004,
                        'user_id' => 201,
                        'payment_id' => 2004,
                        'amount_due' => '1800.00',
                        'amount_paid' => '1800.00',
                        'status' => 'PAID',
                        'proof_file' => null,
                        'proof_binary_present' => false,
                        'paid_at' => '2024-07-02 09:00:00',
                        'submitted_at' => null,
                        'approved_at' => null,
                    ],
                    [
                        'id' => 7005,
                        'user_id' => 201,
                        'payment_id' => 2005,
                        'amount_due' => '2500.00',
                        'amount_paid' => '2000.00',
                        'status' => 'PAID',
                        'proof_file' => 'synthetic/proofs/7005.png',
                        'proof_binary_present' => true,
                        'paid_at' => '2025-07-12 09:00:00',
                        'approved_at' => '2025-07-13 09:00:00',
                    ],
                    [
                        'id' => 7006,
                        'user_id' => 201,
                        'payment_id' => 2006,
                        'amount_due' => '2500.00',
                        'amount_paid' => '3000.00',
                        'status' => 'PAID',
                        'proof_file' => 'synthetic/proofs/7006.png',
                        'proof_binary_present' => true,
                        'paid_at' => '2025-07-14 09:00:00',
                        'approved_at' => '2025-07-15 09:00:00',
                    ],
                    [
                        'id' => 7007,
                        'user_id' => 201,
                        'payment_id' => 2007,
                        'amount_due' => '1900.00',
                        'amount_paid' => '1900.00',
                        'status' => 'PAID',
                        'proof_file' => 'synthetic/proofs/7007.png',
                        'proof_binary_present' => true,
                        'explicitly_excluded' => true,
                    ],
                ],
                'user_payments_archive_2024' => [],
                'balance' => [],
                'user_balance' => [],
            ],
        ];

        $this->withTemporarySyntheticManifest($manifest, function (string $manifestPath) use ($operator): void {
            $this->artisan('acms:stage-legacy-dataset', [
                'manifest' => $manifestPath,
                '--dataset' => 'synthetic-h4-chain-v1',
                '--synthetic' => true,
            ])->assertSuccessful();

            $batch = LegacyImportBatch::query()->where('dataset_id', 'synthetic-h4-chain-v1')->sole();

            $this->artisan('acms:convert-legacy-members', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H2-CHAIN-01',
            ])->assertSuccessful();

            $this->artisan('acms:convert-legacy-obligations', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H3-CHAIN-01',
            ])->assertSuccessful();

            LegacyReconciliationDiscrepancy::query()
                ->where('batch_id', $batch->id)
                ->where('legacy_source_record_ref', '7004')
                ->where('discrepancy_code', LegacyDiscrepancyCode::MissingProofBinary->value)
                ->update([
                    'classification' => LegacyDiscrepancyClassification::SourceGap->value,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                ]);

            $exitCode = Artisan::call('acms:convert-legacy-payments', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H4-CHAIN-01',
            ]);
            $this->assertSame(0, $exitCode, Artisan::output());

            $run = LegacyConversionRun::query()
                ->where('batch_id', $batch->id)
                ->where('conversion_scope', LegacyConversionScope::Payments)
                ->sole();

            $this->assertSame(7, $run->total_units_count);
            $this->assertSame(4, $run->converted_units_count);
            $this->assertSame(2, $run->held_units_count);
            $this->assertSame(1, $run->excluded_units_count);
            $this->assertSame(0, $run->failed_units_count);

            $chainSubmission = PaymentSubmission::query()
                ->where('legacy_source_record_ref', '7001')
                ->with('attempts')
                ->sole();

            $this->assertSame(PaymentSubmissionStatus::Confirmed, $chainSubmission->status);
            $this->assertCount(2, $chainSubmission->attempts);

            $attempt1 = $chainSubmission->attempts[0];
            $attempt2 = $chainSubmission->attempts[1];

            $this->assertSame(1, $attempt1->attempt_number);
            $this->assertNull($attempt1->previous_attempt_id);
            $this->assertFalse($attempt1->is_current);
            $this->assertSame(PaymentReviewDecision::Declined, $attempt1->decision);
            $this->assertSame(PaymentDeclineReason::UnreadableOrWrongProof, $attempt1->decline_reason);
            $this->assertFalse($attempt1->proof_file_missing);
            $this->assertSame('2025-07-08', $attempt1->transfer_date?->toDateString());
            $this->assertSame('2025-07-08T01:00:00+00:00', $attempt1->submitted_at?->utc()->toIso8601String());

            $this->assertSame(2, $attempt2->attempt_number);
            $this->assertSame($attempt1->id, $attempt2->previous_attempt_id);
            $this->assertTrue($attempt2->is_current);
            $this->assertSame(PaymentReviewDecision::Approved, $attempt2->decision);
            $this->assertNull($attempt2->decline_reason);
            $this->assertFalse($attempt2->proof_file_missing);
            $this->assertSame('2025-07-10', $attempt2->transfer_date?->toDateString());
            $this->assertSame('2025-07-10T03:00:00+00:00', $attempt2->submitted_at?->utc()->toIso8601String());
            $this->assertSame('2025-07-11T06:00:00+00:00', $attempt2->decided_at?->utc()->toIso8601String());

            $chainPayment = ConfirmedPayment::query()->where('legacy_source_record_ref', '7001')->sole();
            $this->assertSame($attempt2->id, $chainPayment->payment_review_attempt_id);
            $this->assertSame('2500.00', $chainPayment->confirmed_amount->toDecimalString());

            $awaitingSubmission = PaymentSubmission::query()
                ->where('legacy_source_record_ref', '7002')
                ->with('currentAttempt')
                ->sole();
            $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $awaitingSubmission->status);
            $this->assertTrue($awaitingSubmission->currentAttempt?->submitted_date_unknown);
            $this->assertNull($awaitingSubmission->currentAttempt?->submitted_at);
            $this->assertSame(PaymentReviewDecision::Pending, $awaitingSubmission->currentAttempt?->decision);
            $this->assertNull($awaitingSubmission->confirmedPayment);

            $declinedSubmission = PaymentSubmission::query()
                ->where('legacy_source_record_ref', '7003')
                ->with('currentAttempt')
                ->sole();
            $this->assertSame(PaymentSubmissionStatus::Declined, $declinedSubmission->status);
            $this->assertSame(PaymentReviewDecision::Declined, $declinedSubmission->currentAttempt?->decision);
            $this->assertSame(PaymentDeclineReason::InsufficientAmount, $declinedSubmission->currentAttempt?->decline_reason);
            $this->assertNull($declinedSubmission->confirmedPayment);

            $partialEvidencePayment = ConfirmedPayment::query()
                ->where('legacy_source_record_ref', '7004')
                ->sole();
            $this->assertNull($partialEvidencePayment->payment_submission_id);
            $this->assertNull($partialEvidencePayment->payment_review_attempt_id);
            $this->assertNull($partialEvidencePayment->approved_at);
            $this->assertTrue($partialEvidencePayment->approval_date_unknown);
            $this->assertSame('1800.00', $partialEvidencePayment->confirmed_amount->toDecimalString());
            $this->assertSame(0, PaymentSubmission::query()->where('legacy_source_record_ref', '7004')->count());

            $unitsByKey = LegacyConversionUnit::query()
                ->where('conversion_run_id', $run->id)
                ->get()
                ->keyBy('unit_key');

            $this->assertSame(LegacyConversionUnitStatus::Held, $unitsByKey['user_payments::7005']->status);
            $this->assertSame('unmatched_payment_amount', $unitsByKey['user_payments::7005']->hold_or_failure_code);

            $this->assertSame(LegacyConversionUnitStatus::Held, $unitsByKey['user_payments::7006']->status);
            $this->assertSame('unmatched_payment_amount', $unitsByKey['user_payments::7006']->hold_or_failure_code);

            $this->assertSame(LegacyConversionUnitStatus::Excluded, $unitsByKey['user_payments::7007']->status);

            $this->assertSame(2, ConfirmedPayment::query()->count());
            $this->assertSame(2, PaymentAllocation::query()->count());
            $this->assertSame(3, PaymentSubmission::query()->count());
            $this->assertSame(4, PaymentReviewAttempt::query()->count());
        });
    }

    public function test_converts_one_evidenced_transfer_across_multiple_years_multi_transfer_aggregate_and_rejects_cross_member_grouping(): void
    {
        $operator = User::factory()->create(['email' => 'operator.h4.multi@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $shaTransfer1 = str_repeat('1', 64);
        $shaTransfer2 = str_repeat('2', 64);
        $shaMultiYear = str_repeat('3', 64);

        $manifest = [
            'dataset_id' => 'synthetic-h4-multi-v1',
            'source_label' => 'Synthetic H4 Multi-Year & Multi-Transfer Fixture',
            'is_synthetic' => true,
            'collections' => [
                'member_category' => [
                    ['id' => 1, 'name' => 'Regular Member', 'status' => 'ACTIVE'],
                ],
                'users' => [
                    [
                        'id' => 301,
                        'username' => 'syn_multi_301',
                        'first_name' => 'Sample',
                        'middle_name' => 'M',
                        'last_name' => 'Multiyear',
                        'pma_number' => 'SYN-PMA-0301',
                        'prc_number' => 'SYN-PRC-0301',
                        'member_category_id' => 1,
                        'category_name' => 'Regular Member',
                        'date_of_birth' => '1980-08-08',
                        'status' => 'ACTIVE',
                    ],
                    [
                        'id' => 302,
                        'username' => 'syn_multi_302',
                        'first_name' => 'Sample',
                        'middle_name' => 'N',
                        'last_name' => 'OtherMember',
                        'pma_number' => 'SYN-PMA-0302',
                        'prc_number' => 'SYN-PRC-0302',
                        'member_category_id' => 1,
                        'category_name' => 'Regular Member',
                        'date_of_birth' => '1981-09-09',
                        'status' => 'ACTIVE',
                    ],
                ],
                'payments' => [
                    ['id' => 3001, 'title' => 'FY 2024-2025 Regular Dues', 'amount' => '2200.00', 'status' => 'ACTIVE', 'is_bundled' => true],
                    ['id' => 3002, 'title' => 'FY 2025-2026 Regular Dues', 'amount' => '2500.00', 'status' => 'ACTIVE', 'is_bundled' => true],
                    ['id' => 3003, 'title' => 'FY 2026-2027 Multi-Transfer Dues', 'amount' => '2500.00', 'status' => 'ACTIVE', 'is_bundled' => true],
                    ['id' => 3004, 'title' => 'FY 2023-2024 Cross-Member Attempt', 'amount' => '2000.00', 'status' => 'ACTIVE', 'is_bundled' => true],
                ],
                'payments_archive_2024' => [],
                'user_payments' => [
                    [
                        'id' => 6101,
                        'user_id' => 301,
                        'payment_id' => 3001,
                        'amount_due' => '2200.00',
                        'amount_paid' => '2200.00',
                        'status' => 'PAID',
                        'transfer_group_ref' => 'SYN-XFER-3YR-301',
                        'transfer_date' => '2025-09-10',
                        'submitted_at' => '2025-09-10 10:00:00',
                        'approved_at' => '2025-09-12 15:00:00',
                        'proof_file' => 'synthetic/proofs/multi-3yr.png',
                        'proof_binary_present' => true,
                        'proof_disk' => 'payment_proofs',
                        'proof_storage_key' => 'legacy/multi-3yr.png',
                        'proof_mime_type' => 'image/png',
                        'proof_size_bytes' => 4096,
                        'proof_sha256' => $shaMultiYear,
                    ],
                    [
                        'id' => 6102,
                        'user_id' => 301,
                        'payment_id' => 3002,
                        'amount_due' => '2500.00',
                        'amount_paid' => '2500.00',
                        'status' => 'PAID',
                        'transfer_group_ref' => 'SYN-XFER-3YR-301',
                        'transfer_date' => '2025-09-10',
                        'submitted_at' => '2025-09-10 10:00:00',
                        'approved_at' => '2025-09-12 15:00:00',
                        'proof_file' => 'synthetic/proofs/multi-3yr.png',
                        'proof_binary_present' => true,
                        'proof_disk' => 'payment_proofs',
                        'proof_storage_key' => 'legacy/multi-3yr.png',
                        'proof_mime_type' => 'image/png',
                        'proof_size_bytes' => 4096,
                        'proof_sha256' => $shaMultiYear,
                    ],
                    [
                        'id' => 6103,
                        'user_id' => 301,
                        'payment_id' => 3003,
                        'amount_due' => '2500.00',
                        'amount_paid' => '2500.00',
                        'status' => 'PAID',
                        'proof_file' => 'synthetic/proofs/6103-combined.png',
                        'proof_binary_present' => true,
                        'approved_at' => '2025-10-05 16:00:00',
                        'evidenced_transfers' => [
                            [
                                'transfer_amount' => '1000.00',
                                'transfer_date' => '2025-10-01',
                                'submitted_at' => '2025-10-01 09:00:00',
                                'proof_file' => 'synthetic/proofs/6103-part1.png',
                                'proof_binary_present' => true,
                                'proof_disk' => 'payment_proofs',
                                'proof_storage_key' => 'legacy/6103-part1.png',
                                'proof_mime_type' => 'image/png',
                                'proof_size_bytes' => 1200,
                                'proof_sha256' => $shaTransfer1,
                            ],
                            [
                                'transfer_amount' => '1500.00',
                                'transfer_date' => '2025-10-03',
                                'submitted_at' => '2025-10-03 14:00:00',
                                'proof_file' => 'synthetic/proofs/6103-part2.png',
                                'proof_binary_present' => true,
                                'proof_disk' => 'payment_proofs',
                                'proof_storage_key' => 'legacy/6103-part2.png',
                                'proof_mime_type' => 'image/png',
                                'proof_size_bytes' => 1300,
                                'proof_sha256' => $shaTransfer2,
                            ],
                        ],
                    ],
                    [
                        'id' => 6104,
                        'user_id' => 301,
                        'payment_id' => 3004,
                        'amount_due' => '2000.00',
                        'amount_paid' => '2000.00',
                        'status' => 'PAID',
                        'transfer_group_ref' => 'SYN-XFER-CROSS-MEMBER',
                        'proof_file' => 'synthetic/proofs/cross-301.png',
                        'proof_binary_present' => true,
                        'approved_at' => '2025-10-06 10:00:00',
                    ],
                    [
                        'id' => 6105,
                        'user_id' => 302,
                        'payment_id' => 3004,
                        'amount_due' => '2000.00',
                        'amount_paid' => '2000.00',
                        'status' => 'PAID',
                        'transfer_group_ref' => 'SYN-XFER-CROSS-MEMBER',
                        'proof_file' => 'synthetic/proofs/cross-302.png',
                        'proof_binary_present' => true,
                        'approved_at' => '2025-10-06 10:00:00',
                    ],
                ],
                'user_payments_archive_2024' => [],
                'balance' => [
                    [
                        'id' => 7101,
                        'label' => 'FY 2023-2024 Arrears',
                        'period_start' => '2023-06-01',
                        'period_end' => '2024-05-31',
                        'amount' => '1500.00',
                        'status' => 'ACTIVE',
                        'fiscal_boundary_ambiguous' => false,
                    ],
                ],
                'user_balance' => [
                    [
                        'id' => 8101,
                        'user_id' => 301,
                        'balance_id' => 7101,
                        'covered_period' => '2023-06-01..2024-05-31',
                        'period_start' => '2023-06-01',
                        'period_end' => '2024-05-31',
                        'amount' => '1500.00',
                        'status' => 'PAID',
                        'transfer_group_ref' => 'SYN-XFER-3YR-301',
                        'transfer_date' => '2025-09-10',
                        'submitted_at' => '2025-09-10 10:00:00',
                        'approved_at' => '2025-09-12 15:00:00',
                        'proof_file' => 'synthetic/proofs/multi-3yr.png',
                        'proof_binary_present' => true,
                        'proof_disk' => 'payment_proofs',
                        'proof_storage_key' => 'legacy/multi-3yr.png',
                        'proof_mime_type' => 'image/png',
                        'proof_size_bytes' => 4096,
                        'proof_sha256' => $shaMultiYear,
                    ],
                ],
            ],
        ];

        $this->withTemporarySyntheticManifest($manifest, function (string $manifestPath) use ($operator): void {
            $this->artisan('acms:stage-legacy-dataset', [
                'manifest' => $manifestPath,
                '--dataset' => 'synthetic-h4-multi-v1',
                '--synthetic' => true,
            ])->assertSuccessful();

            $batch = LegacyImportBatch::query()->where('dataset_id', 'synthetic-h4-multi-v1')->sole();

            $this->artisan('acms:convert-legacy-members', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H2-MULTI-01',
            ])->assertSuccessful();

            $this->artisan('acms:convert-legacy-obligations', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H3-MULTI-01',
            ])->assertSuccessful();

            $exitCode = Artisan::call('acms:convert-legacy-payments', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H4-MULTI-01',
            ]);
            $this->assertSame(0, $exitCode, Artisan::output());

            $run = LegacyConversionRun::query()
                ->where('batch_id', $batch->id)
                ->where('conversion_scope', LegacyConversionScope::Payments)
                ->sole();

            $this->assertSame(6, $run->total_units_count);
            $this->assertSame(2, $run->converted_units_count);
            $this->assertSame(2, $run->reused_units_count);
            $this->assertSame(2, $run->held_units_count);
            $this->assertSame(0, $run->failed_units_count);

            $this->assertSame(2, ConfirmedPayment::query()->count());
            $this->assertSame(4, PaymentAllocation::query()->count());

            $multiYearPayment = ConfirmedPayment::query()
                ->where('legacy_source_collection', LegacySourceCollection::UserBalance->value)
                ->where('legacy_source_record_ref', '8101')
                ->with(['allocations.obligation', 'paymentSubmission.obligations', 'paymentReviewAttempt'])
                ->sole();

            $this->assertSame('6200.00', $multiYearPayment->confirmed_amount->toDecimalString());
            $this->assertCount(3, $multiYearPayment->allocations);
            $this->assertCount(3, $multiYearPayment->paymentSubmission?->obligations ?? []);
            $this->assertCount(3, $multiYearPayment->paymentReviewAttempt?->claimed_obligations_snapshot ?? []);

            $allocatedAmounts = $multiYearPayment->allocations
                ->map(static fn (PaymentAllocation $allocation): string => $allocation->allocated_amount->toDecimalString())
                ->sort()
                ->values()
                ->all();
            $this->assertSame(['1500.00', '2200.00', '2500.00'], $allocatedAmounts);

            $aggregatePayment = ConfirmedPayment::query()
                ->where('legacy_source_collection', LegacySourceCollection::UserPayments->value)
                ->where('legacy_source_record_ref', '6103')
                ->with(['transfers.allocations', 'allocations'])
                ->sole();

            $this->assertSame('2500.00', $aggregatePayment->confirmed_amount->toDecimalString());
            $this->assertCount(1, $aggregatePayment->allocations);
            $this->assertCount(2, $aggregatePayment->transfers);
            $this->assertSame(
                ['1000.00', '1500.00'],
                $aggregatePayment->transfers->map(static fn (ConfirmedPaymentTransfer $transfer): string => $transfer->transfer_amount->toDecimalString())->all(),
            );

            $unitsByKey = LegacyConversionUnit::query()
                ->where('conversion_run_id', $run->id)
                ->get()
                ->keyBy('unit_key');

            $this->assertSame(LegacyConversionUnitStatus::Held, $unitsByKey['user_payments::6104']->status);
            $this->assertSame('cross_member_transfer_group', $unitsByKey['user_payments::6104']->hold_or_failure_code);
            $this->assertSame(LegacyConversionUnitStatus::Held, $unitsByKey['user_payments::6105']->status);
            $this->assertSame('cross_member_transfer_group', $unitsByKey['user_payments::6105']->hold_or_failure_code);

            $replayExit = Artisan::call('acms:convert-legacy-payments', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H4-MULTI-02',
            ]);
            $this->assertSame(0, $replayExit, Artisan::output());
            $this->assertSame(2, ConfirmedPayment::query()->count());
            $this->assertSame(4, PaymentAllocation::query()->count());
            $this->assertSame(3, ConfirmedPaymentTransfer::query()->count());
        });
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @param  callable(string): void  $callback
     */
    private function withTemporarySyntheticManifest(array $manifest, callable $callback): void
    {
        $tempRoot = sys_get_temp_dir().'/acms-h4-cli-'.uniqid('', true);
        mkdir($tempRoot, 0755, true);
        $manifestPath = $tempRoot.'/manifest.json';
        file_put_contents($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));

        $originalRoot = config('acms.legacy_staging.approved_synthetic_root');
        config()->set('acms.legacy_staging.approved_synthetic_root', $tempRoot);

        try {
            $callback($manifestPath);
        } finally {
            config()->set('acms.legacy_staging.approved_synthetic_root', $originalRoot);
            @unlink($manifestPath);
            @rmdir($tempRoot);
        }
    }
}
