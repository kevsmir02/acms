<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

class FiscalYearPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ManageFinanceSchedules);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ManageFinanceSchedules);
    }
}
