<?php

namespace App\Policies;

use App\Enums\LegacyMediaCategory;
use App\Enums\LegacyMediaDisposition;
use App\Enums\MemberStanding;
use App\Enums\Permission;
use App\Models\LegacyMediaArtifact;
use App\Models\Member;
use App\Models\User;

class LegacyMediaArtifactPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActivated()
            && $user->hasPermission(Permission::ViewMigrationReconciliation);
    }

    public function view(User $user, LegacyMediaArtifact $artifact): bool
    {
        return $user->isActivated()
            && $user->hasPermission(Permission::ViewMigrationReconciliation);
    }

    public function retrieve(User $user, LegacyMediaArtifact $artifact): bool
    {
        if (
            ! $user->isActivated()
            || $artifact->disposition !== LegacyMediaDisposition::Recovered
            || $artifact->is_restricted
            || $artifact->owner_member_id === null
        ) {
            return false;
        }

        if ($user->hasPermission(Permission::ViewMigrationReconciliation)) {
            return true;
        }

        if (
            $artifact->media_category === LegacyMediaCategory::Proof
            && (
                $user->hasPermission(Permission::VerifyPayments)
                || $user->hasPermission(Permission::CorrectPaidAllocations)
                || $user->hasPermission(Permission::SubmitPaymentsOnBehalf)
            )
        ) {
            return true;
        }

        if ($user->member_id !== null && $user->member_id === $artifact->owner_member_id) {
            $owner = $artifact->relationLoaded('ownerMember')
                ? $artifact->ownerMember
                : Member::query()->find($artifact->owner_member_id);

            return $owner instanceof Member && $owner->standing === MemberStanding::Active;
        }

        return false;
    }
}
