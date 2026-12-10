<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\PaymentSubmission;
use App\Models\User;

class PaymentSubmissionPolicy
{
    public function viewVerificationQueue(User $user): bool
    {
        return $user->hasPermission(Permission::VerifyPayments);
    }

    public function viewForVerification(User $user, PaymentSubmission $submission): bool
    {
        return $user->hasPermission(Permission::VerifyPayments);
    }

    public function confirm(User $user, PaymentSubmission $submission): bool
    {
        return $user->hasPermission(Permission::VerifyPayments);
    }

    public function decline(User $user, PaymentSubmission $submission): bool
    {
        return $user->hasPermission(Permission::VerifyPayments);
    }
}
