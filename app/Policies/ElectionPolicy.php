<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Election;
use App\Models\User;

class ElectionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ViewElections)
            || $user->hasPermission(Permission::ManageElectionSetup)
            || $user->hasPermission(Permission::ManageElectionVoterRoll)
            || $user->hasPermission(Permission::ViewElectionParticipation)
            || $user->hasPermission(Permission::ViewElectionCounts)
            || $user->hasPermission(Permission::ViewElectionInterimCounts)
            || $user->hasPermission(Permission::CertifyElectionResults);
    }

    public function view(User $user, Election $election): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ManageElectionSetup);
    }

    public function manageSetup(User $user, Election $election): bool
    {
        return $user->hasPermission(Permission::ManageElectionSetup);
    }

    public function viewVoterRoll(User $user, Election $election): bool
    {
        return $user->hasPermission(Permission::ViewElections)
            || $user->hasPermission(Permission::ManageElectionSetup)
            || $user->hasPermission(Permission::ManageElectionVoterRoll);
    }

    public function manageVoterRoll(User $user, Election $election): bool
    {
        return $user->hasPermission(Permission::ManageElectionVoterRoll);
    }

    public function viewParticipation(User $user, ?Election $election = null): bool
    {
        return $user->hasPermission(Permission::ViewElectionParticipation);
    }

    public function viewCounts(User $user, ?Election $election = null): bool
    {
        return $user->hasPermission(Permission::ViewElectionCounts);
    }

    public function viewInterimCounts(User $user, Election $election): bool
    {
        return $user->hasPermission(Permission::ViewElectionCounts)
            && $user->hasPermission(Permission::ViewElectionInterimCounts)
            && $election->interim_counts_authorized;
    }

    public function certifyResults(User $user, ?Election $election = null): bool
    {
        return $user->hasPermission(Permission::CertifyElectionResults);
    }

    public function openVoting(User $user, Election $election): bool
    {
        return false;
    }
}
