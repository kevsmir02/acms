<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\LegacyElectionArchive;
use App\Models\User;

class LegacyElectionArchivePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActivated()
            && $user->hasPermission(Permission::ViewElectionArchives);
    }

    public function view(User $user, LegacyElectionArchive $archive): bool
    {
        return $user->isActivated()
            && $user->hasPermission(Permission::ViewElectionArchives);
    }

    public function downloadCustodyDossier(User $user, LegacyElectionArchive $archive): bool
    {
        return $user->isActivated()
            && $user->hasPermission(Permission::ViewElectionArchives);
    }

    public function preserve(User $user): bool
    {
        return $user->isActivated()
            && $user->hasPermission(Permission::PreserveElectionArchives);
    }

    public function discloseNamedBallots(User $user, LegacyElectionArchive $archive): bool
    {
        return false;
    }

    public function promoteToCertifiedResult(User $user, LegacyElectionArchive $archive): bool
    {
        return false;
    }
}
