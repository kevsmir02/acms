<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\HistoricalCogsRecord;
use App\Support\Certificates\HistoricalCogsArtifactStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class HistoricalCogsDownloadController
{
    public function show(
        Request $request,
        string $historicalRecord,
        HistoricalCogsArtifactStorage $artifactStorage,
    ): Response {
        $user = $request->user();

        if ($user === null || ! $user->isActivated()) {
            abort(403);
        }

        $isAuthorizedStaff = $user->hasPermission(Permission::ViewCogsCertificates);
        $isEligibleGate06Member = config('acms.historical_cogs.member_portal_visibility_gate_06_approved') === true
            && $user->member_id !== null;

        if (! $isAuthorizedStaff && ! $isEligibleGate06Member) {
            abort(403);
        }

        $recordId = filter_var($historicalRecord, FILTER_VALIDATE_INT);

        if ($recordId === false || $recordId <= 0) {
            abort($isAuthorizedStaff ? 404 : 403);
        }

        $record = HistoricalCogsRecord::query()->find($recordId);

        if (! $record instanceof HistoricalCogsRecord) {
            abort($isAuthorizedStaff ? 404 : 403);
        }

        Gate::forUser($user)->authorize('download', $record);

        return $artifactStorage->streamVerifiedOriginal($record);
    }
}
