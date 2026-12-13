<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ReturnedControlNumber;
use App\Models\User;

class ReturnedControlNumberPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ViewReturnedControlNumbers);
    }

    public function view(User $user, ReturnedControlNumber $returnedControl): bool
    {
        return $user->hasPermission(Permission::ViewReturnedControlNumbers);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::RecordReturnedControlNumbers);
    }

    public function retire(User $user, ReturnedControlNumber $returnedControl): bool
    {
        return $user->hasPermission(Permission::RecordReturnedControlNumbers);
    }
}
