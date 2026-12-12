<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\LegacyImportBatch;
use App\Models\User;

class LegacyImportBatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ViewMigrationReconciliation);
    }

    public function view(User $user, LegacyImportBatch $batch): bool
    {
        return $user->hasPermission(Permission::ViewMigrationReconciliation);
    }

    public function runConversion(User $user, LegacyImportBatch $batch): bool
    {
        return $user->isActivated()
            && $user->hasPermission(Permission::RecordMigrationDispositions);
    }
}
