<?php

namespace App\Actions\Finance;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\ObligationStatus;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\PaymentSubmitterRole;
use App\Models\Obligation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use App\Support\Finance\PaymentProofStorage;
use App\Support\Finance\StoredPaymentProof;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ReplacePaymentProof
{
    public function __construct(
        private readonly ObligationSettlementGuard $settlementGuard,
        private readonly PaymentProofStorage $proofStorage,
    ) {}

    /**
     * @param  list<int>|null  $obligationIds
     */
    public function execute(
        User $actor,
        PaymentSubmission $submission,
        PaymentSubmitterRole $submittedByRole,
        Money $submittedAmount,
        ?CarbonImmutable $transferDate,
        UploadedFile $proofFile,
        ?array $obligationIds = null,
    ): PaymentReviewAttempt {
        if (! $submittedAmount->isPositive()) {
            throw ValidationException::withMessages([
                'submitted_amount' => 'Submitted amount must be greater than 0.00.',
            ]);
        }

        /** @var list<int>|null $requestedIds */
        $requestedIds = null;

        if ($obligationIds !== null) {
            $requestedIds = array_values(array_unique(array_map('intval', $obligationIds)));
            sort($requestedIds, SORT_NUMERIC);

            if ($requestedIds === []) {
                throw ValidationException::withMessages([
                    'obligation_ids' => 'Select at least one unpaid obligation that this payment covers.',
                ]);
            }
        }

        $validatedProof = $this->proofStorage->validate($proofFile);

        /** @var StoredPaymentProof|null $storedProof */
        $storedProof = null;

        try {
            /** @var PaymentReviewAttempt $replacementAttempt */
            $replacementAttempt = DB::transaction(function () use (
                $actor,
                $submission,
                $submittedByRole,
                $submittedAmount,
                $transferDate,
                $requestedIds,
                $validatedProof,
                &$storedProof,
            ): PaymentReviewAttempt {
                $lockedSubmission = PaymentSubmission::query()
                    ->whereKey($submission->id)
                    ->lockForUpdate()
                    ->first();

                if (! $lockedSubmission instanceof PaymentSubmission) {
                    throw ValidationException::withMessages([
                        'submission' => 'The payment submission could not be found.',
                    ]);
                }

                $lockedAttempts = PaymentReviewAttempt::query()
                    ->where('payment_submission_id', $lockedSubmission->id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $currentAttempt = $lockedAttempts->firstWhere('is_current', true);

                if (
                    $lockedSubmission->status !== PaymentSubmissionStatus::Declined
                    || ! $currentAttempt instanceof PaymentReviewAttempt
                    || $currentAttempt->decision !== PaymentReviewDecision::Declined
                ) {
                    throw ValidationException::withMessages([
                        'submission' => 'Replacement payment proofs can only be uploaded for declined submissions.',
                    ]);
                }

                $existingIds = PaymentSubmissionObligation::query()
                    ->where('payment_submission_id', $lockedSubmission->id)
                    ->orderBy('obligation_id')
                    ->pluck('obligation_id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->all();

                $targetIds = $requestedIds ?? $existingIds;

                if ($targetIds === []) {
                    throw ValidationException::withMessages([
                        'obligation_ids' => 'Select at least one unpaid obligation that this payment covers.',
                    ]);
                }

                $lockIds = array_values(array_unique(array_merge($existingIds, $targetIds)));
                sort($lockIds, SORT_NUMERIC);

                $lockedObligations = Obligation::query()
                    ->whereIn('id', $lockIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $lockedObligations->load([
                    'fiscalYear:id,label',
                    'balanceDefinition:id,title',
                ]);

                $claimedSnapshot = [];

                foreach ($targetIds as $obligationId) {
                    $obligation = $lockedObligations->get($obligationId);

                    if (! $obligation instanceof Obligation) {
                        throw ValidationException::withMessages([
                            'obligation_ids' => 'One or more selected obligations could not be found.',
                        ]);
                    }

                    if ($obligation->member_id !== $lockedSubmission->member_id) {
                        throw ValidationException::withMessages([
                            'obligation_ids' => 'All selected obligations must belong to the member record.',
                        ]);
                    }

                    if ($obligation->status !== ObligationStatus::Active) {
                        throw ValidationException::withMessages([
                            'obligation_ids' => 'Voided obligations cannot be included in a replacement payment proof.',
                        ]);
                    }

                    if (! $obligation->amount_owed->isPositive()) {
                        throw ValidationException::withMessages([
                            'obligation_ids' => 'Obligations with PHP 0.00 amount owed cannot be included in a replacement payment proof.',
                        ]);
                    }

                    $settlementStatus = $this->settlementGuard->inspect($obligation);

                    if ($settlementStatus->hasConfirmedSettlement()) {
                        throw ValidationException::withMessages([
                            'obligation_ids' => 'One or more referenced obligations have already been paid.',
                        ]);
                    }

                    if ($settlementStatus->hasActiveAwaitingReviewSubmissions) {
                        throw ValidationException::withMessages([
                            'obligation_ids' => 'One or more referenced obligations already have an active payment submission awaiting review.',
                        ]);
                    }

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

                if ($requestedIds !== null) {
                    $hasReplaceableCoveredObligation = false;

                    foreach ($existingIds as $existingObligationId) {
                        $existingObligation = $lockedObligations->get($existingObligationId);

                        if (
                            ! $existingObligation instanceof Obligation
                            || $existingObligation->member_id !== $lockedSubmission->member_id
                            || $existingObligation->status !== ObligationStatus::Active
                            || ! $existingObligation->amount_owed->isPositive()
                        ) {
                            continue;
                        }

                        $existingSettlementStatus = $this->settlementGuard->inspect($existingObligation);

                        if (
                            ! $existingSettlementStatus->hasConfirmedSettlement()
                            && ! $existingSettlementStatus->hasActiveAwaitingReviewSubmissions
                        ) {
                            $hasReplaceableCoveredObligation = true;

                            break;
                        }
                    }

                    if (! $hasReplaceableCoveredObligation) {
                        throw ValidationException::withMessages([
                            'submission' => 'This declined submission no longer has any payable covered obligations eligible for replacement.',
                        ]);
                    }
                }

                $storedProof = $this->proofStorage->store($validatedProof);
                $submittedAt = CarbonImmutable::now('UTC');

                $currentAttempt->update([
                    'is_current' => false,
                ]);

                if ($targetIds !== $existingIds) {
                    $removedIds = array_values(array_diff($existingIds, $targetIds));
                    $addedIds = array_values(array_diff($targetIds, $existingIds));

                    if ($removedIds !== []) {
                        PaymentSubmissionObligation::query()
                            ->where('payment_submission_id', $lockedSubmission->id)
                            ->whereIn('obligation_id', $removedIds)
                            ->delete();
                    }

                    foreach ($addedIds as $addedId) {
                        PaymentSubmissionObligation::query()->create([
                            'payment_submission_id' => $lockedSubmission->id,
                            'obligation_id' => $addedId,
                        ]);
                    }
                }

                $newAttempt = PaymentReviewAttempt::query()->create([
                    'payment_submission_id' => $lockedSubmission->id,
                    'attempt_number' => $currentAttempt->attempt_number + 1,
                    'previous_attempt_id' => $currentAttempt->id,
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

                $lockedSubmission->update([
                    'submitted_amount' => $submittedAmount,
                    'transfer_date' => $transferDate,
                    'status' => PaymentSubmissionStatus::AwaitingReview,
                ]);

                return $newAttempt;
            });

            return $replacementAttempt;
        } catch (Throwable $exception) {
            if ($storedProof !== null) {
                $this->proofStorage->deleteQuietly($storedProof);
            }

            throw $exception;
        }
    }
}
