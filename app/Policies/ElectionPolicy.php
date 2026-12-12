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
            || $user->hasPermission(Permission::ManageElectionVoterRoll);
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
        return $this->viewAny($user);
    }

    public function manageVoterRoll(User $user, Election $election): bool
    {
        return $user->hasPermission(Permission::ManageElectionVoterRoll);
    }

    public function openVoting(User $user, Election $election): bool
    {
        return false;
    }
}
