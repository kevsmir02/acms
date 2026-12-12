<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ReturnedControlBatch;
use App\Models\User;

class ReturnedControlBatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ViewReturnedControlNumbers);
    }

    public function view(User $user, ReturnedControlBatch $batch): bool
    {
        return $user->hasPermission(Permission::ViewReturnedControlNumbers);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::RecordReturnedControlNumbers);
    }
}
