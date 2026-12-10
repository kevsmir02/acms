<?php

namespace App\Actions\Finance;

use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Models\Obligation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DeclinePaymentSubmission
{
    public function execute(
        User $actor,
        PaymentSubmission $submission,
        int $paymentReviewAttemptId,
        PaymentDeclineReason $declineReason,
        ?string $decisionNotes = null,
    ): PaymentReviewAttempt {
        $trimmedNotes = $decisionNotes !== null && trim($decisionNotes) !== ''
            ? trim($decisionNotes)
            : null;

        /** @var PaymentReviewAttempt $declinedAttempt */
        $declinedAttempt = DB::transaction(static function () use (
            $actor,
            $submission,
            $paymentReviewAttemptId,
            $declineReason,
            $trimmedNotes,
        ): PaymentReviewAttempt {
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

            if ($referencedObligationIds !== []) {
                Obligation::query()
                    ->whereIn('id', $referencedObligationIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
            }

            $decidedAt = CarbonImmutable::now('UTC');

            $targetAttempt->update([
                'decision' => PaymentReviewDecision::Declined,
                'decided_by_user_id' => $actor->id,
                'decided_at' => $decidedAt,
                'decline_reason' => $declineReason,
                'decision_notes' => $trimmedNotes,
            ]);

            $lockedSubmission->update([
                'status' => PaymentSubmissionStatus::Declined,
            ]);

            return $targetAttempt;
        });

        return $declinedAttempt;
    }
}
