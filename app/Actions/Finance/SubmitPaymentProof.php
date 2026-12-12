<?php

namespace App\Actions\Finance;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\ObligationStatus;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\PaymentSubmitterRole;
use App\Models\ConfirmedPayment;
use App\Models\ConfirmedPaymentTransfer;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use App\Support\Finance\PaymentProofStorage;
use App\Support\Finance\StoredPaymentProof;
use App\Support\Money\Money;
use App\Support\Money\MoneyTotal;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class SubmitPaymentProof
{
    public function __construct(
        private readonly ObligationSettlementGuard $settlementGuard,
        private readonly PaymentProofStorage $proofStorage,
    ) {}

    /**
     * @param  list<int>  $obligationIds
     */
    public function execute(
        User $actor,
        Member $member,
        PaymentSubmitterRole $submittedByRole,
        Money $submittedAmount,
        ?CarbonImmutable $transferDate,
        array $obligationIds,
        UploadedFile $proofFile,
        ?int $additionalTransferForSubmissionId = null,
    ): PaymentSubmission {
        if (! $submittedAmount->isPositive()) {
            throw ValidationException::withMessages([
                'submitted_amount' => 'Submitted amount must be greater than 0.00.',
            ]);
        }

        $targetIds = array_values(array_unique(array_map('intval', $obligationIds)));
        sort($targetIds, SORT_NUMERIC);

        if ($targetIds === []) {
            throw ValidationException::withMessages([
                'obligation_ids' => 'Select at least one unpaid obligation that this payment covers.',
            ]);
        }

        $validatedProof = $this->proofStorage->validate($proofFile);

        /** @var StoredPaymentProof|null $storedProof */
        $storedProof = null;

        try {
            /** @var PaymentSubmission $submission */
            $submission = DB::transaction(function () use (
                $actor,
                $member,
                $submittedByRole,
                $submittedAmount,
                $transferDate,
                $targetIds,
                $validatedProof,
                $additionalTransferForSubmissionId,
                &$storedProof,
            ): PaymentSubmission {
                $lockedObligations = Obligation::query()
                    ->whereIn('id', $targetIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($lockedObligations->count() !== count($targetIds)) {
                    throw ValidationException::withMessages([
                        'obligation_ids' => 'One or more selected obligations could not be found.',
                    ]);
                }

                $lockedObligations->load([
                    'fiscalYear:id,label',
                    'balanceDefinition:id,title',
                ]);

                $claimedSnapshot = [];
                $hasAnyAwaitingReview = false;
                /** @var list<Money> $owedAmounts */
                $owedAmounts = [];

                foreach ($lockedObligations as $obligation) {
                    if ($obligation->member_id !== $member->id) {
                        throw ValidationException::withMessages([
                            'obligation_ids' => 'All selected obligations must belong to the member record.',
                        ]);
                    }

                    if ($obligation->status !== ObligationStatus::Active) {
                        throw ValidationException::withMessages([
                            'obligation_ids' => 'Voided obligations cannot be included in a payment submission.',
                        ]);
                    }

                    if (! $obligation->amount_owed->isPositive()) {
                        throw ValidationException::withMessages([
                            'obligation_ids' => 'Obligations with PHP 0.00 amount owed cannot be included in a payment proof submission.',
                        ]);
                    }

                    $settlementStatus = $this->settlementGuard->inspect($obligation);

                    if ($settlementStatus->hasConfirmedSettlement()) {
                        throw ValidationException::withMessages([
                            'obligation_ids' => 'One or more selected obligations have already been paid.',
                        ]);
                    }

                    if ($settlementStatus->hasActiveAwaitingReviewSubmissions) {
                        $hasAnyAwaitingReview = true;
                    }

                    $owedAmounts[] = $obligation->amount_owed;

                    $balanceDefinition = $obligation->balanceDefinition;
                    $title = $obligation->original_schedule_snapshot['name']
                        ?? ($balanceDefinition !== null ? $balanceDefinition->title : null)
                        ?? $obligation->obligation_kind->label();

                    $fiscalYearLabel = $obligation->fiscalYear !== null
                        ? $obligation->fiscalYear->label
                        : ($obligation->original_schedule_snapshot['fiscalYearLabel'] ?? null);

                    $claimedSnapshot[] = [
                        'obligationId' => (string) $obligation->id,
                        'title' => $title,
                        'obligationKind' => $obligation->obligation_kind->value,
                        'fiscalYearLabel' => $fiscalYearLabel,
                        'coveredPeriodLabel' => $obligation->covered_period_label,
                        'amountOwed' => $obligation->amount_owed->toDecimalString(),
                    ];
                }

                if ($this->proofMatchesConfirmedTransfer($member->id, $validatedProof->sha256)) {
                    throw ValidationException::withMessages([
                        'proof_file' => 'This payment proof file matches a previously confirmed payment transfer and cannot be reused.',
                    ]);
                }

                if ($hasAnyAwaitingReview || $additionalTransferForSubmissionId !== null) {
                    $activeSubmissions = PaymentSubmission::query()
                        ->with([
                            'currentAttempt',
                            'obligationLinks:id,payment_submission_id,obligation_id',
                        ])
                        ->where('status', PaymentSubmissionStatus::AwaitingReview->value)
                        ->whereHas('obligationLinks', static function ($query) use ($targetIds): void {
                            $query->whereIn('obligation_id', $targetIds);
                        })
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();

                    if ($activeSubmissions->isEmpty()) {
                        throw ValidationException::withMessages([
                            'obligation_ids' => 'Additional transfer proofs can only be linked to an active awaiting-review submission covering the exact same obligation(s).',
                        ]);
                    }

                    if (
                        $additionalTransferForSubmissionId !== null
                        && ! $activeSubmissions->contains('id', $additionalTransferForSubmissionId)
                    ) {
                        throw ValidationException::withMessages([
                            'obligation_ids' => 'Additional transfer proofs can only be linked to an active awaiting-review submission covering the exact same obligation(s).',
                        ]);
                    }

                    /** @var list<Money> $pendingAmounts */
                    $pendingAmounts = [];

                    foreach ($activeSubmissions as $activeSubmission) {
                        if ($activeSubmission->member_id !== $member->id) {
                            throw ValidationException::withMessages([
                                'obligation_ids' => 'One or more selected obligations already have an active payment submission awaiting review.',
                            ]);
                        }

                        $activeObligationIds = $activeSubmission->obligationLinks
                            ->pluck('obligation_id')
                            ->map(static fn (mixed $id): int => (int) $id)
                            ->all();
                        sort($activeObligationIds, SORT_NUMERIC);

                        if ($activeObligationIds !== $targetIds) {
                            throw ValidationException::withMessages([
                                'obligation_ids' => 'One or more selected obligations already have an active payment submission awaiting review.',
                            ]);
                        }

                        $activeAttempt = $activeSubmission->currentAttempt;
                        $activeAmount = $activeAttempt instanceof PaymentReviewAttempt
                            ? $activeAttempt->submitted_amount
                            : $activeSubmission->submitted_amount;

                        $pendingAmounts[] = $activeAmount;
                    }

                    $totalOwed = MoneyTotal::sum($owedAmounts);
                    $pendingAggregateTotal = MoneyTotal::sum($pendingAmounts);
                    $remainingResidual = $totalOwed->subtract($pendingAggregateTotal);

                    if (! $remainingResidual->isPositive()) {
                        throw ValidationException::withMessages([
                            'obligation_ids' => 'One or more selected obligations already have an active payment submission awaiting review.',
                        ]);
                    }

                    foreach ($activeSubmissions as $activeSubmission) {
                        $activeAttempt = $activeSubmission->currentAttempt;

                        if (
                            $activeAttempt instanceof PaymentReviewAttempt
                            && $activeAttempt->proof_sha256 !== null
                            && hash_equals($activeAttempt->proof_sha256, $validatedProof->sha256)
                        ) {
                            throw ValidationException::withMessages([
                                'proof_file' => 'This payment proof file matches an existing submission for the same obligation(s). Upload the separate transfer receipt for the additional transfer instead.',
                            ]);
                        }
                    }
                }

                $storedProof = $this->proofStorage->store($validatedProof);
                $submittedAt = CarbonImmutable::now('UTC');

                $submission = PaymentSubmission::query()->create([
                    'member_id' => $member->id,
                    'created_by_user_id' => $actor->id,
                    'submitted_by_role' => $submittedByRole,
                    'submitted_amount' => $submittedAmount,
                    'transfer_date' => $transferDate,
                    'status' => PaymentSubmissionStatus::AwaitingReview,
                ]);

                foreach ($lockedObligations as $obligation) {
                    PaymentSubmissionObligation::query()->create([
                        'payment_submission_id' => $submission->id,
                        'obligation_id' => $obligation->id,
                    ]);
                }

                PaymentReviewAttempt::query()->create([
                    'payment_submission_id' => $submission->id,
                    'attempt_number' => 1,
                    'previous_attempt_id' => null,
                    'is_current' => true,
                    'submitted_by_user_id' => $actor->id,
                    'submitted_by_role' => $submittedByRole,
                    'submitted_amount' => $submittedAmount,
                    'transfer_date' => $transferDate,
                    'claimed_obligations_snapshot' => $claimedSnapshot,
                    'submitted_at' => $submittedAt,
                    'submitted_date_unknown' => false,
                    'proof_disk' => $storedProof->disk,
                    'proof_storage_key' => $storedProof->storageKey,
                    'proof_mime_type' => $storedProof->mimeType,
                    'proof_size_bytes' => $storedProof->sizeBytes,
                    'proof_sha256' => $storedProof->sha256,
                    'proof_file_missing' => false,
                    'decision' => PaymentReviewDecision::Pending,
                ]);

                return $submission;
            });

            return $submission;
        } catch (Throwable $exception) {
            if ($storedProof !== null) {
                $this->proofStorage->deleteQuietly($storedProof);
            }

            throw $exception;
        }
    }

    private function proofMatchesConfirmedTransfer(int $memberId, string $proofSha256): bool
    {
        $matchesTransfer = ConfirmedPaymentTransfer::query()
            ->join('confirmed_payments', 'confirmed_payments.id', '=', 'confirmed_payment_transfers.confirmed_payment_id')
            ->where('confirmed_payments.member_id', $memberId)
            ->where('confirmed_payment_transfers.proof_sha256', $proofSha256)
            ->exists();

        if ($matchesTransfer) {
            return true;
        }

        return ConfirmedPayment::query()
            ->join('payment_review_attempts', 'payment_review_attempts.id', '=', 'confirmed_payments.payment_review_attempt_id')
            ->where('confirmed_payments.member_id', $memberId)
            ->where('payment_review_attempts.proof_sha256', $proofSha256)
            ->exists();
    }
}
