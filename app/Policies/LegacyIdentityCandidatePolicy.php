<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\LegacyIdentityCandidate;
use App\Models\User;

class LegacyIdentityCandidatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ViewMigrationReconciliation);
    }

    public function view(User $user, LegacyIdentityCandidate $candidate): bool
    {
        return $user->hasPermission(Permission::ViewMigrationReconciliation);
    }

    public function recordDecision(User $user, ?LegacyIdentityCandidate $candidate = null): bool
    {
        return $user->hasPermission(Permission::RecordMigrationDispositions);
    }

    public function reviewChangedDecision(User $user, ?LegacyIdentityCandidate $candidate = null): bool
    {
        return $user->hasPermission(Permission::RecordMigrationDispositions);
    }

    public function applyMapping(User $user, ?LegacyIdentityCandidate $candidate = null): bool
    {
        return $user->hasPermission(Permission::RecordMigrationDispositions)
            && $user->hasPermission(Permission::ManageMembers);
    }

    public function attemptExistingAccountMerge(User $user): bool
    {
        return $user->hasPermission(Permission::RecordMigrationDispositions)
            && $user->hasPermission(Permission::ManageMembers);
    }
}
