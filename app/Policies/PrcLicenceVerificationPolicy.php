<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\PrcLicenceVerification;
use App\Models\User;

class PrcLicenceVerificationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ViewCogsEligibility);
    }

    public function view(User $user, PrcLicenceVerification $verification): bool
    {
        return $user->hasPermission(Permission::ViewCogsEligibility);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::VerifyPrcLicenceEvidence);
    }
}
