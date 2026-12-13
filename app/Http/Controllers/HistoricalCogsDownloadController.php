<?php

namespace App\Http\Controllers;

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

        if ($user === null) {
            abort(403);
        }

        $recordId = filter_var($historicalRecord, FILTER_VALIDATE_INT);

        if ($recordId === false || $recordId <= 0) {
            abort(404);
        }

        $record = HistoricalCogsRecord::query()->findOrFail($recordId);

        Gate::forUser($user)->authorize('download', $record);

        return $artifactStorage->streamVerifiedOriginal($record);
    }
}
