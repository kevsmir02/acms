<?php

namespace App\Policies;

use App\Enums\MigrationRehearsalStatus;
use App\Enums\Permission;
use App\Models\MigrationRehearsalRun;
use App\Models\User;

class MigrationRehearsalRunPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActivated()
            && $user->hasPermission(Permission::ViewMigrationReconciliation);
    }

    public function view(User $user, MigrationRehearsalRun $run): bool
    {
        return $user->isActivated()
            && $user->hasPermission(Permission::ViewMigrationReconciliation);
    }

    public function rehearse(User $user): bool
    {
        return $user->isActivated()
            && $user->hasPermission(Permission::RecordMigrationDispositions);
    }

    public function freezeSource(User $user): bool
    {
        return $user->isActivated()
            && $user->hasPermission(Permission::RecordMigrationDispositions);
    }

    public function executeLiveCutover(User $user): bool
    {
        return false;
    }

    public function executeReverseTransfer(User $user, MigrationRehearsalRun $run): bool
    {
        if (! $user->isActivated() || ! $user->hasPermission(Permission::RecordMigrationDispositions)) {
            return false;
        }

        if ($run->status !== MigrationRehearsalStatus::Completed || $run->manifest_unaccounted_count !== 0) {
            return false;
        }

        return config('acms.migration_rehearsal.reverse_transfer_release_authority_approved') === true;
    }
}
