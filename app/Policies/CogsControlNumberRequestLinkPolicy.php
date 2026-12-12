<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\CogsControlNumberRequestLink;
use App\Models\User;

class CogsControlNumberRequestLinkPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ViewPmaRemittanceFilings);
    }

    public function view(User $user, CogsControlNumberRequestLink $requestLink): bool
    {
        return $user->hasPermission(Permission::ViewPmaRemittanceFilings);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::LinkCogsControlNumberRequests);
    }
}
