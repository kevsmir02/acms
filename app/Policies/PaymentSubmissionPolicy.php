<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\PaymentSubmission;
use App\Models\User;

class PaymentSubmissionPolicy
{
    public function viewVerificationQueue(User $user): bool
    {
        return $user->hasPermission(Permission::VerifyPayments)
            || $user->hasPermission(Permission::CorrectPaidAllocations);
    }

    public function viewForVerification(User $user, PaymentSubmission $submission): bool
    {
        return $user->hasPermission(Permission::VerifyPayments)
            || $user->hasPermission(Permission::CorrectPaidAllocations);
    }

    public function confirm(User $user, PaymentSubmission $submission): bool
    {
        return $user->hasPermission(Permission::VerifyPayments);
    }

    public function decline(User $user, PaymentSubmission $submission): bool
    {
        return $user->hasPermission(Permission::VerifyPayments);
    }

    public function correctPaidAllocation(User $user, PaymentSubmission $submission): bool
    {
        return $user->hasPermission(Permission::CorrectPaidAllocations);
    }

    public function replaceOwn(User $user, PaymentSubmission $submission): bool
    {
        return $user->member_id !== null && $user->member_id === $submission->member_id;
    }

    public function submitOnBehalf(User $user): bool
    {
        return $user->hasPermission(Permission::SubmitPaymentsOnBehalf);
    }

    public function replaceOnBehalf(User $user, PaymentSubmission $submission): bool
    {
        return $user->hasPermission(Permission::SubmitPaymentsOnBehalf);
    }
}
