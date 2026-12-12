<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\CogsCertificate;
use App\Models\User;

class CogsCertificatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ViewCogsCertificates);
    }

    public function view(User $user, CogsCertificate $certificate): bool
    {
        return $user->hasPermission(Permission::ViewCogsCertificates);
    }

    public function issue(User $user): bool
    {
        return $user->hasPermission(Permission::IssueCogsCertificates);
    }

    public function release(User $user, CogsCertificate $certificate): bool
    {
        return $user->hasPermission(Permission::ReleaseCogsCertificates);
    }

    public function replace(User $user, CogsCertificate $certificate): bool
    {
        return $user->hasPermission(Permission::RecordCogsCertificateDispositions)
            && $user->hasPermission(Permission::IssueCogsCertificates);
    }

    public function withdraw(User $user, CogsCertificate $certificate): bool
    {
        return $user->hasPermission(Permission::RecordCogsCertificateDispositions);
    }

    public function download(User $user, CogsCertificate $certificate): bool
    {
        if ($user->hasPermission(Permission::ViewCogsCertificates)) {
            return true;
        }

        if ($user->member_id !== null && $user->member_id === $certificate->member_id) {
            return $certificate->isReleased() && ! $certificate->isDisposed();
        }

        return false;
    }
}
