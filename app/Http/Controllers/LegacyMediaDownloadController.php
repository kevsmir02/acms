<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\LegacyMediaArtifact;
use App\Support\LegacyStaging\LegacyMediaArtifactStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LegacyMediaDownloadController
{
    public function show(
        Request $request,
        string $artifact,
        LegacyMediaArtifactStorage $artifactStorage,
    ): StreamedResponse {
        $user = $request->user();

        if ($user === null || ! $user->isActivated()) {
            abort(403);
        }

        $isAuthorizedStaff = $user->hasPermission(Permission::ViewMigrationReconciliation)
            || $user->hasPermission(Permission::VerifyPayments)
            || $user->hasPermission(Permission::CorrectPaidAllocations)
            || $user->hasPermission(Permission::SubmitPaymentsOnBehalf);

        if (! $isAuthorizedStaff && $user->member_id === null) {
            abort(403);
        }

        $artifactId = filter_var($artifact, FILTER_VALIDATE_INT);

        if ($artifactId === false || $artifactId <= 0) {
            abort($isAuthorizedStaff ? 404 : 403);
        }

        $record = LegacyMediaArtifact::query()
            ->with('ownerMember:id,standing')
            ->find($artifactId);

        if (! $record instanceof LegacyMediaArtifact) {
            abort($isAuthorizedStaff ? 404 : 403);
        }

        Gate::forUser($user)->authorize('retrieve', $record);

        $download = $request->boolean('download');

        return $artifactStorage->streamResponse($record, $download);
    }
}
