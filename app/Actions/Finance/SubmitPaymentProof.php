<?php

namespace App\Actions\Finance;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\ObligationStatus;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\PaymentSubmitterRole;
use App\Models\Member;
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
                        throw ValidationException::withMessages([
                            'obligation_ids' => 'One or more selected obligations already have an active payment submission awaiting review.',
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
}
