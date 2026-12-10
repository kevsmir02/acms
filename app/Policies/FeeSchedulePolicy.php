<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\FeeSchedule;
use App\Models\User;

class FeeSchedulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ManageFinanceSchedules);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ManageFinanceSchedules);
    }

    public function update(User $user, FeeSchedule $feeSchedule): bool
    {
        return $user->hasPermission(Permission::ManageFinanceSchedules);
    }

    public function deactivate(User $user, FeeSchedule $feeSchedule): bool
    {
        return $user->hasPermission(Permission::ManageFinanceSchedules);
    }
}
