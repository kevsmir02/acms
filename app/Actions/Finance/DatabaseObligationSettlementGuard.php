<?php

namespace App\Actions\Finance;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\PaymentSubmissionStatus;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentSubmissionObligation;
use App\Support\Finance\ObligationSettlementStatus;

class DatabaseObligationSettlementGuard implements ObligationSettlementGuard
{
    public function inspect(Obligation $obligation): ObligationSettlementStatus
    {
        $hasPaymentAllocations = PaymentAllocation::query()
            ->where('obligation_id', $obligation->id)
            ->exists();

        $statuses = PaymentSubmissionObligation::query()
            ->join('payment_submissions', 'payment_submissions.id', '=', 'payment_submission_obligations.payment_submission_id')
            ->where('payment_submission_obligations.obligation_id', $obligation->id)
            ->whereIn('payment_submissions.status', [
                PaymentSubmissionStatus::Confirmed->value,
                PaymentSubmissionStatus::AwaitingReview->value,
            ])
            ->distinct()
            ->pluck('payment_submissions.status')
            ->all();

        $hasConfirmedSubmission = in_array(PaymentSubmissionStatus::Confirmed->value, $statuses, true);
        $hasActiveAwaitingReviewSubmissions = in_array(PaymentSubmissionStatus::AwaitingReview->value, $statuses, true);

        return new ObligationSettlementStatus(
            hasConfirmedPayments: $hasPaymentAllocations || $hasConfirmedSubmission,
            hasPaymentAllocations: $hasPaymentAllocations,
            hasActiveAwaitingReviewSubmissions: $hasActiveAwaitingReviewSubmissions,
        );
    }
}
