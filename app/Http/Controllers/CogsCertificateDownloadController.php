<?php

namespace App\Http\Controllers;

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

        $certificateId = filter_var($certificate, FILTER_VALIDATE_INT);

        if ($certificateId === false || $certificateId <= 0) {
            abort(404);
        }

        $record = CogsCertificate::query()
            ->with(['release', 'disposition'])
            ->findOrFail($certificateId);

        Gate::forUser($user)->authorize('download', $record);

        return $artifactStorage->streamResponse($record);
    }
}
