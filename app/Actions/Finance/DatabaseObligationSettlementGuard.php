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

        $hasActiveAwaitingReviewSubmissions = PaymentSubmissionObligation::query()
            ->join('payment_submissions', 'payment_submissions.id', '=', 'payment_submission_obligations.payment_submission_id')
            ->where('payment_submission_obligations.obligation_id', $obligation->id)
            ->where('payment_submissions.status', PaymentSubmissionStatus::AwaitingReview->value)
            ->exists();

        $hasUnreallocatedConfirmedSubmission = PaymentSubmissionObligation::query()
            ->join('payment_submissions', 'payment_submissions.id', '=', 'payment_submission_obligations.payment_submission_id')
            ->where('payment_submission_obligations.obligation_id', $obligation->id)
            ->where('payment_submissions.status', PaymentSubmissionStatus::Confirmed->value)
            ->whereRaw(<<<'SQL'
                NOT EXISTS (
                    SELECT 1
                    FROM confirmed_payments cp
                    INNER JOIN paid_allocation_corrections pac ON pac.confirmed_payment_id = cp.id
                    WHERE cp.payment_submission_id = payment_submissions.id
                )
                AND NOT EXISTS (
                    SELECT 1
                    FROM confirmed_payment_transfers cpt
                    INNER JOIN paid_allocation_corrections pac ON pac.confirmed_payment_id = cpt.confirmed_payment_id
                    WHERE cpt.payment_submission_id = payment_submissions.id
                )
            SQL)
            ->exists();

        return new ObligationSettlementStatus(
            hasConfirmedPayments: $hasPaymentAllocations || $hasUnreallocatedConfirmedSubmission,
            hasPaymentAllocations: $hasPaymentAllocations,
            hasActiveAwaitingReviewSubmissions: $hasActiveAwaitingReviewSubmissions,
        );
    }
}
