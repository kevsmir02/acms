<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Obligation;
use App\Models\User;

class ObligationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ManageFinanceAssessments);
    }

    public function assign(User $user): bool
    {
        return $user->hasPermission(Permission::ManageFinanceAssessments);
    }

    public function encodeBalance(User $user): bool
    {
        return $user->hasPermission(Permission::ManageFinanceAssessments);
    }

    public function dismissReview(User $user, Obligation $obligation): bool
    {
        return $user->hasPermission(Permission::ManageFinanceAssessments);
    }

    public function revise(User $user, Obligation $obligation): bool
    {
        return $user->hasPermission(Permission::ManageFinanceAssessments);
    }

    public function void(User $user, Obligation $obligation): bool
    {
        return $user->hasPermission(Permission::ManageFinanceAssessments);
    }
}
