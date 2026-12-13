<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\CogsCertificate;
use App\Support\Certificates\CogsCertificateArtifactStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CogsCertificateDownloadController
{
    public function show(
        Request $request,
        string $certificate,
        CogsCertificateArtifactStorage $artifactStorage,
    ): StreamedResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $isAuthorizedStaff = $user->hasPermission(Permission::ViewCogsCertificates);

        if (! $isAuthorizedStaff && $user->member_id === null) {
            abort(403);
        }

        $certificateId = filter_var($certificate, FILTER_VALIDATE_INT);

        if ($certificateId === false || $certificateId <= 0) {
            abort($isAuthorizedStaff ? 404 : 403);
        }

        $record = CogsCertificate::query()
            ->with(['release', 'disposition'])
            ->find($certificateId);

        if (! $record instanceof CogsCertificate) {
            abort($isAuthorizedStaff ? 404 : 403);
        }

        Gate::forUser($user)->authorize('download', $record);

        return $artifactStorage->streamResponse($record);
    }
}
