<?php

namespace App\Actions\Finance;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\ObligationStatus;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Models\ConfirmedPayment;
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
     */
    public function execute(
        User $actor,
        PaymentSubmission $submission,
        int $paymentReviewAttemptId,
        array $allocations,
        ?string $decisionNotes = null,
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

        $trimmedNotes = $decisionNotes !== null && trim($decisionNotes) !== ''
            ? trim($decisionNotes)
            : null;

        /** @var ConfirmedPayment $confirmedPayment */
        $confirmedPayment = DB::transaction(function () use (
            $actor,
            $submission,
            $paymentReviewAttemptId,
            $allocationsByObligationId,
            $trimmedNotes,
        ): ConfirmedPayment {
            $lockedSubmission = PaymentSubmission::query()
                ->whereKey($submission->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedSubmission instanceof PaymentSubmission) {
                throw StalePaymentReviewAttemptException::forAttempt();
            }

            $lockedAttempts = PaymentReviewAttempt::query()
                ->where('payment_submission_id', $lockedSubmission->id)
                ->where(static function (Builder $query) use ($paymentReviewAttemptId): void {
                    $query->whereKey($paymentReviewAttemptId)
                        ->orWhere('is_current', true);
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $targetAttempt = $lockedAttempts->firstWhere('id', $paymentReviewAttemptId);

            if (
                $lockedSubmission->status !== PaymentSubmissionStatus::AwaitingReview
                || ! $targetAttempt instanceof PaymentReviewAttempt
                || ! $targetAttempt->is_current
                || $targetAttempt->decision !== PaymentReviewDecision::Pending
            ) {
                throw StalePaymentReviewAttemptException::forAttempt();
            }

            $referencedObligationIds = PaymentSubmissionObligation::query()
                ->where('payment_submission_id', $lockedSubmission->id)
                ->orderBy('obligation_id')
                ->pluck('obligation_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            if ($referencedObligationIds === []) {
                throw ValidationException::withMessages([
                    'allocations' => 'This submission does not reference any obligations and cannot be confirmed.',
                ]);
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

                if (! $obligation instanceof Obligation || $obligation->member_id !== $lockedSubmission->member_id) {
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
            $submittedAmount = $targetAttempt->submitted_amount;

            if (! $confirmedTotal->equals($submittedAmount)) {
                $variance = MoneyTotal::fromMoney($submittedAmount)->subtract($confirmedTotal);

                if ($variance->isNegative()) {
                    throw ValidationException::withMessages([
                        'allocations' => sprintf(
                            'Submitted amount PHP %s has a shortfall of PHP %s against the confirmed obligation total PHP %s. Decline with insufficient amount instead.',
                            $submittedAmount->toDecimalString(),
                            $variance->abs()->toDecimalString(),
                            $confirmedTotal->toDecimalString(),
                        ),
                    ]);
                }

                throw ValidationException::withMessages([
                    'allocations' => sprintf(
                        'Submitted amount PHP %s exceeds the confirmed obligation total PHP %s by PHP %s. Unallocated excess cannot be confirmed automatically.',
                        $submittedAmount->toDecimalString(),
                        $confirmedTotal->toDecimalString(),
                        $variance->toDecimalString(),
                    ),
                ]);
            }

            $approvedAt = CarbonImmutable::now('UTC');

            $targetAttempt->update([
                'decision' => PaymentReviewDecision::Approved,
                'decided_by_user_id' => $actor->id,
                'decided_at' => $approvedAt,
                'decline_reason' => null,
                'decision_notes' => $trimmedNotes,
            ]);

            $lockedSubmission->update([
                'status' => PaymentSubmissionStatus::Confirmed,
            ]);

            $confirmedPayment = ConfirmedPayment::query()->create([
                'payment_submission_id' => $lockedSubmission->id,
                'payment_review_attempt_id' => $targetAttempt->id,
                'member_id' => $lockedSubmission->member_id,
                'confirmed_amount' => $submittedAmount,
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

            return $confirmedPayment;
        });

        return $confirmedPayment;
    }
}
