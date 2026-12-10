<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\MembershipClassification;
use App\Models\User;

class MembershipClassificationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ManageClassifications);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ManageClassifications);
    }

    public function update(User $user, MembershipClassification $classification): bool
    {
        return $user->hasPermission(Permission::ManageClassifications);
    }

    public function deactivate(User $user, MembershipClassification $classification): bool
    {
        return $user->hasPermission(Permission::ManageClassifications);
    }
}
