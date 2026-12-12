<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Member;
use App\Models\User;

class MemberPolicy
{
    public function viewOwnProfile(User $user, Member $member): bool
    {
        return $user->member_id !== null && $user->member_id === $member->id;
    }

    public function updateOwnProfile(User $user, Member $member): bool
    {
        return $user->member_id !== null && $user->member_id === $member->id;
    }

    public function viewOwnObligations(User $user, Member $member): bool
    {
        return $user->member_id !== null && $user->member_id === $member->id;
    }

    public function viewOwnCogsStatus(User $user, Member $member): bool
    {
        return $user->member_id !== null && $user->member_id === $member->id;
    }

    public function submitOwnPaymentProof(User $user, Member $member): bool
    {
        return $user->member_id !== null && $user->member_id === $member->id;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::BrowseRoster);
    }

    public function view(User $user, Member $member): bool
    {
        return $user->hasPermission(Permission::BrowseRoster);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ManageMembers);
    }

    public function update(User $user, ?Member $member = null): bool
    {
        return $user->hasPermission(Permission::ManageMembers);
    }

    public function provisionSignInAccount(User $user, ?Member $member = null): bool
    {
        return $user->hasPermission(Permission::ProvisionAccounts);
    }

    public function submitPaymentOnBehalf(User $user, ?Member $member = null): bool
    {
        return $user->hasPermission(Permission::SubmitPaymentsOnBehalf);
    }
}
