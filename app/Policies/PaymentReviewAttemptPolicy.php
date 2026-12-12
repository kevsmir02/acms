<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\PaymentReviewAttempt;
use App\Models\User;

class PaymentReviewAttemptPolicy
{
    public function viewProof(User $user, PaymentReviewAttempt $attempt): bool
    {
        if (
            $user->hasPermission(Permission::VerifyPayments)
            || $user->hasPermission(Permission::CorrectPaidAllocations)
            || $user->hasPermission(Permission::SubmitPaymentsOnBehalf)
        ) {
            return true;
        }

        if ($user->member_id === null || ! $attempt->is_current) {
            return false;
        }

        $submission = $attempt->paymentSubmission;

        return $submission !== null && $user->member_id === $submission->member_id;
    }
}
