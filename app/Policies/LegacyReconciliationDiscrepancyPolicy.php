<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\User;

class LegacyReconciliationDiscrepancyPolicy
{
    public function recordDisposition(User $user, ?LegacyReconciliationDiscrepancy $discrepancy = null): bool
    {
        return $user->hasPermission(Permission::RecordMigrationDispositions);
    }
}
