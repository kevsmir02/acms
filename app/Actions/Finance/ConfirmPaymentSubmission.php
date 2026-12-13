<?php

namespace App\Actions\Finance;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\ObligationStatus;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Models\ConfirmedPayment;
use App\Models\ConfirmedPaymentTransfer;
use App\Models\ConfirmedPaymentTransferAllocation;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use App\Support\Money\Money;
use App\Support\Money\MoneyTotal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConfirmPaymentSubmission
{
    public function __construct(
        private readonly ObligationSettlementGuard $settlementGuard,
    ) {}

    /**
     * @param  list<array{obligation_id: int, allocated_amount: Money}>  $allocations
     * @param  list<array{payment_submission_id: int, payment_review_attempt_id: int}>  $additionalTransfers
     */
    public function execute(
        User $actor,
        PaymentSubmission $submission,
        int $paymentReviewAttemptId,
        array $allocations,
        ?string $decisionNotes = null,
        array $additionalTransfers = [],
    ): ConfirmedPayment {
        if ($allocations === []) {
            throw ValidationException::withMessages([
                'allocations' => 'Explicitly confirm at least one referenced obligation to approve this payment.',
            ]);
        }

        /** @var array<int, Money> $allocationsByObligationId */
        $allocationsByObligationId = [];

        foreach ($allocations as $item) {
            $obligationId = $item['obligation_id'];
            $allocatedAmount = $item['allocated_amount'];

            if (isset($allocationsByObligationId[$obligationId])) {
                throw ValidationException::withMessages([
                    'allocations' => 'Each obligation may only be confirmed once in a payment confirmation.',
                ]);
            }

            if (! $allocatedAmount->isPositive()) {
                throw ValidationException::withMessages([
                    'allocations' => 'Each confirmed allocation amount must be greater than 0.00.',
                ]);
            }

            $allocationsByObligationId[$obligationId] = $allocatedAmount;
        }

        /** @var array<int, int> $requestedAttemptBySubmissionId */
        $requestedAttemptBySubmissionId = [
            $submission->id => $paymentReviewAttemptId,
        ];
        /** @var array<int, true> $seenAttemptIds */
        $seenAttemptIds = [
            $paymentReviewAttemptId => true,
        ];

        foreach ($additionalTransfers as $transferItem) {
            $transferSubmissionId = $transferItem['payment_submission_id'];
            $transferAttemptId = $transferItem['payment_review_attempt_id'];

            if (isset($requestedAttemptBySubmissionId[$transferSubmissionId])) {
                throw ValidationException::withMessages([
                    'additional_transfers' => 'Each transfer submission may only be included once in a payment confirmation.',
                ]);
            }

            if (isset($seenAttemptIds[$transferAttemptId])) {
                throw ValidationException::withMessages([
                    'additional_transfers' => 'Each payment review attempt may only be included once in a payment confirmation.',
                ]);
            }

            $requestedAttemptBySubmissionId[$transferSubmissionId] = $transferAttemptId;
            $seenAttemptIds[$transferAttemptId] = true;
        }

        $isAggregate = count($requestedAttemptBySubmissionId) > 1;
        $allSubmissionIds = array_keys($requestedAttemptBySubmissionId);
        sort($allSubmissionIds, SORT_NUMERIC);
        $allAttemptIds = array_values($requestedAttemptBySubmissionId);
        sort($allAttemptIds, SORT_NUMERIC);

        $trimmedNotes = $decisionNotes !== null && trim($decisionNotes) !== ''
            ? trim($decisionNotes)
            : null;

        /** @var ConfirmedPayment $confirmedPayment */
        $confirmedPayment = DB::transaction(function () use (
            $actor,
            $submission,
            $requestedAttemptBySubmissionId,
            $allSubmissionIds,
            $allAttemptIds,
            $isAggregate,
            $allocationsByObligationId,
            $trimmedNotes,
        ): ConfirmedPayment {
            $lockedSubmissions = PaymentSubmission::query()
                ->whereIn('id', $allSubmissionIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $primarySubmission = $lockedSubmissions->get($submission->id);

            if (! $primarySubmission instanceof PaymentSubmission) {
                throw StalePaymentReviewAttemptException::forAttempt();
            }

            $lockedAttempts = PaymentReviewAttempt::query()
                ->whereIn('payment_submission_id', $allSubmissionIds)
                ->where(static function (Builder $query) use ($allAttemptIds): void {
                    $query->whereIn('id', $allAttemptIds)
                        ->orWhere('is_current', true);
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /** @var list<array{submission: PaymentSubmission, attempt: PaymentReviewAttempt}> $participatingTransfers */
            $participatingTransfers = [];
            /** @var array<string, true> $seenProofHashes */
            $seenProofHashes = [];

            foreach ($allSubmissionIds as $targetSubmissionId) {
                $lockedSubmission = $lockedSubmissions->get($targetSubmissionId);
                $expectedAttemptId = $requestedAttemptBySubmissionId[$targetSubmissionId];

                if (! $lockedSubmission instanceof PaymentSubmission) {
                    throw StalePaymentReviewAttemptException::forAttempt();
                }

                if ($lockedSubmission->member_id !== $primarySubmission->member_id) {
                    throw ValidationException::withMessages([
                        'additional_transfers' => 'Combined transfers must belong to the same member record.',
                    ]);
                }

                $targetAttempt = $lockedAttempts->first(
                    static fn (PaymentReviewAttempt $attempt): bool => $attempt->id === $expectedAttemptId
                        && $attempt->payment_submission_id === $lockedSubmission->id,
                );

                if (
                    $lockedSubmission->status !== PaymentSubmissionStatus::AwaitingReview
                    || ! $targetAttempt instanceof PaymentReviewAttempt
                    || ! $targetAttempt->is_current
                    || $targetAttempt->decision !== PaymentReviewDecision::Pending
                ) {
                    throw StalePaymentReviewAttemptException::forAttempt();
                }

                if ($isAggregate && $targetAttempt->proof_sha256 !== null) {
                    if (isset($seenProofHashes[$targetAttempt->proof_sha256])) {
                        throw ValidationException::withMessages([
                            'additional_transfers' => 'Duplicate or reused payment proof detected across combined transfers. Each transfer must have distinct supporting proof.',
                        ]);
                    }

                    $seenProofHashes[$targetAttempt->proof_sha256] = true;
                }

                $participatingTransfers[] = [
                    'submission' => $lockedSubmission,
                    'attempt' => $targetAttempt,
                ];
            }

            $alreadyConfirmedTransferExists = ConfirmedPaymentTransfer::query()
                ->whereIn('payment_submission_id', $allSubmissionIds)
                ->orWhereIn('payment_review_attempt_id', $allAttemptIds)
                ->exists();

            if ($alreadyConfirmedTransferExists) {
                throw StalePaymentReviewAttemptException::forAttempt();
            }

            if ($isAggregate && $seenProofHashes !== []) {
                $reusedConfirmedProof = ConfirmedPaymentTransfer::query()
                    ->join('confirmed_payments', 'confirmed_payments.id', '=', 'confirmed_payment_transfers.confirmed_payment_id')
                    ->where('confirmed_payments.member_id', $primarySubmission->member_id)
                    ->whereIn('confirmed_payment_transfers.proof_sha256', array_keys($seenProofHashes))
                    ->exists();

                if ($reusedConfirmedProof) {
                    throw ValidationException::withMessages([
                        'additional_transfers' => 'One or more included proofs match a previously confirmed payment transfer and cannot be reused.',
                    ]);
                }
            }

            $obligationLinksBySubmission = PaymentSubmissionObligation::query()
                ->whereIn('payment_submission_id', $allSubmissionIds)
                ->orderBy('obligation_id')
                ->get(['payment_submission_id', 'obligation_id'])
                ->groupBy('payment_submission_id');

            $referencedObligationIds = $obligationLinksBySubmission
                ->get($primarySubmission->id, collect())
                ->pluck('obligation_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            if ($referencedObligationIds === []) {
                throw ValidationException::withMessages([
                    'allocations' => 'This submission does not reference any obligations and cannot be confirmed.',
                ]);
            }

            foreach ($allSubmissionIds as $targetSubmissionId) {
                if ($targetSubmissionId === $primarySubmission->id) {
                    continue;
                }

                $transferObligationIds = $obligationLinksBySubmission
                    ->get($targetSubmissionId, collect())
                    ->pluck('obligation_id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->all();

                if ($transferObligationIds !== $referencedObligationIds) {
                    throw ValidationException::withMessages([
                        'additional_transfers' => 'Combined transfers must reference the exact same obligation(s).',
                    ]);
                }
            }

            $lockedObligations = Obligation::query()
                ->whereIn('id', $referencedObligationIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $referencedIdLookup = array_fill_keys($referencedObligationIds, true);

            foreach (array_keys($allocationsByObligationId) as $requestedObligationId) {
                if (! isset($referencedIdLookup[$requestedObligationId])) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Every confirmed allocation must reference an obligation explicitly included in this submission.',
                    ]);
                }
            }

            foreach ($referencedObligationIds as $referencedId) {
                if (! isset($allocationsByObligationId[$referencedId])) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Confirm every obligation claimed on this submission at its exact full amount, or decline the submission if the coverage does not match.',
                    ]);
                }
            }

            /** @var list<Money> $confirmedAmounts */
            $confirmedAmounts = [];

            foreach ($referencedObligationIds as $obligationId) {
                $obligation = $lockedObligations->get($obligationId);

                if (! $obligation instanceof Obligation || $obligation->member_id !== $primarySubmission->member_id) {
                    throw ValidationException::withMessages([
                        'allocations' => 'One or more referenced obligations could not be verified for this member.',
                    ]);
                }

                if ($obligation->status !== ObligationStatus::Active) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Voided obligations cannot be confirmed for payment allocation.',
                    ]);
                }

                $settlementStatus = $this->settlementGuard->inspect($obligation);

                if ($settlementStatus->hasConfirmedSettlement()) {
                    throw ValidationException::withMessages([
                        'allocations' => 'One or more referenced obligations have already been paid or allocated.',
                    ]);
                }

                $allocatedAmount = $allocationsByObligationId[$obligationId];

                if (! $allocatedAmount->equals($obligation->amount_owed)) {
                    if ($allocatedAmount->lessThan($obligation->amount_owed)) {
                        throw ValidationException::withMessages([
                            'allocations' => sprintf(
                                'Partial allocations are not allowed. Allocation PHP %s is less than the full amount owed PHP %s.',
                                $allocatedAmount->toDecimalString(),
                                $obligation->amount_owed->toDecimalString(),
                            ),
                        ]);
                    }

                    throw ValidationException::withMessages([
                        'allocations' => sprintf(
                            'Over-allocation is not allowed. Allocation PHP %s exceeds the full amount owed PHP %s.',
                            $allocatedAmount->toDecimalString(),
                            $obligation->amount_owed->toDecimalString(),
                        ),
                    ]);
                }

                $confirmedAmounts[] = $allocatedAmount;
            }

            $confirmedTotal = MoneyTotal::sum($confirmedAmounts);
            $transferSubmittedTotal = MoneyTotal::sum(
                array_map(
                    static fn (array $entry): Money => $entry['attempt']->submitted_amount,
                    $participatingTransfers,
                ),
            );

            if (! $confirmedTotal->equals($transferSubmittedTotal)) {
                $variance = $transferSubmittedTotal->subtract($confirmedTotal);

                if ($variance->isNegative()) {
                    if ($isAggregate) {
                        throw ValidationException::withMessages([
                            'allocations' => sprintf(
                                'Combined transfer total PHP %s has a shortfall of PHP %s against the confirmed obligation total PHP %s. Settlement requires the exact full amount owed.',
                                $transferSubmittedTotal->toDecimalString(),
                                $variance->abs()->toDecimalString(),
                                $confirmedTotal->toDecimalString(),
                            ),
                        ]);
                    }

                    throw ValidationException::withMessages([
                        'allocations' => sprintf(
                            'Submitted amount PHP %s has a shortfall of PHP %s against the confirmed obligation total PHP %s. Decline with insufficient amount instead.',
                            $transferSubmittedTotal->toDecimalString(),
                            $variance->abs()->toDecimalString(),
                            $confirmedTotal->toDecimalString(),
                        ),
                    ]);
                }

                if ($isAggregate) {
                    throw ValidationException::withMessages([
                        'allocations' => sprintf(
                            'Combined transfer total PHP %s exceeds the confirmed obligation total PHP %s by PHP %s. Unallocated excess cannot be confirmed automatically.',
                            $transferSubmittedTotal->toDecimalString(),
                            $confirmedTotal->toDecimalString(),
                            $variance->toDecimalString(),
                        ),
                    ]);
                }

                throw ValidationException::withMessages([
                    'allocations' => sprintf(
                        'Submitted amount PHP %s exceeds the confirmed obligation total PHP %s by PHP %s. Unallocated excess cannot be confirmed automatically.',
                        $transferSubmittedTotal->toDecimalString(),
                        $confirmedTotal->toDecimalString(),
                        $variance->toDecimalString(),
                    ),
                ]);
            }

            usort($participatingTransfers, static function (array $left, array $right): int {
                $leftDate = $left['attempt']->transfer_date?->toDateString()
                    ?? $left['submission']->transfer_date?->toDateString();
                $rightDate = $right['attempt']->transfer_date?->toDateString()
                    ?? $right['submission']->transfer_date?->toDateString();

                if ($leftDate !== $rightDate) {
                    if ($leftDate === null) {
                        return 1;
                    }

                    if ($rightDate === null) {
                        return -1;
                    }

                    return strcmp($leftDate, $rightDate);
                }

                return $left['submission']->id <=> $right['submission']->id;
            });

            $approvedAt = CarbonImmutable::now('UTC');

            foreach ($participatingTransfers as $entry) {
                $entry['attempt']->update([
                    'decision' => PaymentReviewDecision::Approved,
                    'decided_by_user_id' => $actor->id,
                    'decided_at' => $approvedAt,
                    'decline_reason' => null,
                    'decision_notes' => $trimmedNotes,
                ]);

                $entry['submission']->update([
                    'status' => PaymentSubmissionStatus::Confirmed,
                ]);
            }

            $primaryAttempt = $lockedAttempts->first(
                static fn (PaymentReviewAttempt $attempt): bool => $attempt->id === $requestedAttemptBySubmissionId[$primarySubmission->id],
            );

            $confirmedPayment = ConfirmedPayment::query()->create([
                'payment_submission_id' => $primarySubmission->id,
                'payment_review_attempt_id' => $primaryAttempt instanceof PaymentReviewAttempt ? $primaryAttempt->id : null,
                'member_id' => $primarySubmission->member_id,
                'confirmed_amount' => Money::fromDecimalString($confirmedTotal->toDecimalString()),
                'approved_by_user_id' => $actor->id,
                'approved_at' => $approvedAt,
                'approval_date_unknown' => false,
            ]);

            foreach ($referencedObligationIds as $obligationId) {
                PaymentAllocation::query()->create([
                    'confirmed_payment_id' => $confirmedPayment->id,
                    'obligation_id' => $obligationId,
                    'allocated_amount' => $allocationsByObligationId[$obligationId],
                ]);
            }

            /** @var array<int, int> $remainingByObligationMinor */
            $remainingByObligationMinor = [];

            foreach ($referencedObligationIds as $obligationId) {
                $remainingByObligationMinor[$obligationId] = $allocationsByObligationId[$obligationId]->minorUnits();
            }

            foreach ($participatingTransfers as $entry) {
                $transferSubmission = $entry['submission'];
                $transferAttempt = $entry['attempt'];
                $transferDate = $transferAttempt->transfer_date ?? $transferSubmission->transfer_date;

                $confirmedTransfer = ConfirmedPaymentTransfer::query()->create([
                    'confirmed_payment_id' => $confirmedPayment->id,
                    'payment_submission_id' => $transferSubmission->id,
                    'payment_review_attempt_id' => $transferAttempt->id,
                    'transfer_amount' => $transferAttempt->submitted_amount,
                    'transfer_date' => $transferDate,
                    'proof_sha256' => $transferAttempt->proof_sha256,
                ]);

                $remainingTransferMinor = $transferAttempt->submitted_amount->minorUnits();

                foreach ($referencedObligationIds as $obligationId) {
                    if ($remainingTransferMinor <= 0) {
                        break;
                    }

                    $obligationRemaining = $remainingByObligationMinor[$obligationId];

                    if ($obligationRemaining <= 0) {
                        continue;
                    }

                    $appliedMinor = min($remainingTransferMinor, $obligationRemaining);
                    $remainingByObligationMinor[$obligationId] -= $appliedMinor;
                    $remainingTransferMinor -= $appliedMinor;

                    ConfirmedPaymentTransferAllocation::query()->create([
                        'confirmed_payment_transfer_id' => $confirmedTransfer->id,
                        'obligation_id' => $obligationId,
                        'allocated_amount' => Money::fromMinorUnits($appliedMinor),
                    ]);
                }
            }

            return $confirmedPayment;
        });

        return $confirmedPayment;
    }
}
