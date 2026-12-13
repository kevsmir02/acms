<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\HistoricalCogsRecord;
use App\Models\User;

class HistoricalCogsRecordPolicy
{
    public function import(User $user): bool
    {
        return $user->isActivated()
            && $user->hasPermission(Permission::RecordMigrationDispositions);
    }

    public function viewAny(User $user): bool
    {
        return $user->isActivated()
            && $user->hasPermission(Permission::ViewCogsCertificates);
    }

    public function view(User $user, HistoricalCogsRecord $record): bool
    {
        return $user->isActivated()
            && $user->hasPermission(Permission::ViewCogsCertificates);
    }

    public function download(User $user, HistoricalCogsRecord $record): bool
    {
        if (! $user->isActivated()) {
            return false;
        }

        if ($user->hasPermission(Permission::ViewCogsCertificates)) {
            return true;
        }

        if (config('acms.historical_cogs.member_portal_visibility_gate_06_approved') !== true) {
            return false;
        }

        if ($user->member_id === null || $record->member_id === null || $user->member_id !== $record->member_id) {
            return false;
        }

        return $record->isIssuedOriginal();
    }
}
