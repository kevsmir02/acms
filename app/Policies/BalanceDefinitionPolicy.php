<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\User;

class BalanceDefinitionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ManageFinanceSchedules);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ManageFinanceSchedules);
    }

    public function update(User $user, BalanceDefinition $balanceDefinition): bool
    {
        return $user->hasPermission(Permission::ManageFinanceSchedules);
    }

    public function deactivate(User $user, BalanceDefinition $balanceDefinition): bool
    {
        return $user->hasPermission(Permission::ManageFinanceSchedules);
    }
}
