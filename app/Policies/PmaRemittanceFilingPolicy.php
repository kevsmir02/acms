<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\PmaRemittanceFiling;
use App\Models\User;

class PmaRemittanceFilingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ViewPmaRemittanceFilings);
    }

    public function view(User $user, PmaRemittanceFiling $filing): bool
    {
        return $user->hasPermission(Permission::ViewPmaRemittanceFilings);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::RecordPmaRemittanceFilings);
    }

    public function downloadArtifact(User $user, PmaRemittanceFiling $filing): bool
    {
        return $user->hasPermission(Permission::ViewPmaRemittanceFilings);
    }

    public function linkRequest(User $user, PmaRemittanceFiling $filing): bool
    {
        return $user->hasPermission(Permission::LinkCogsControlNumberRequests);
    }

    public function recordCoverage(User $user, PmaRemittanceFiling $filing): bool
    {
        return $user->hasPermission(Permission::RecordPmaRemittanceFilings);
    }
}
