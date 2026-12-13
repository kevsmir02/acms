<?php

namespace App\Http\Controllers;

use App\Http\Presenters\MigrationRehearsalPresenter;
use App\Models\MigrationRecoveryRehearsal;
use App\Models\MigrationRehearsalRun;
use App\Models\MigrationSourceFreeze;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffMigrationRehearsalController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', MigrationRehearsalRun::class);

        $rehearsals = MigrationRehearsalRun::query()
            ->with('initiatedByUser:id,email')
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->get();

        $sourceFreezes = MigrationSourceFreeze::query()
            ->with([
                'frozenByUser:id,email',
                'finalDeltaAppliedByUser:id,email',
            ])
            ->orderByDesc('frozen_at')
            ->orderByDesc('id')
            ->get();

        $recoveryRehearsals = MigrationRecoveryRehearsal::query()
            ->with('initiatedByUser:id,email')
            ->orderByDesc('captured_at')
            ->orderByDesc('id')
            ->get();

        return Inertia::render(
            'staff/migration/rehearsals/index',
            MigrationRehearsalPresenter::indexPage(
                rehearsals: $rehearsals,
                sourceFreezes: $sourceFreezes,
                recoveryRehearsals: $recoveryRehearsals,
            ),
        );
    }

    public function show(Request $request, string $rehearsal): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', MigrationRehearsalRun::class);

        $rehearsalId = filter_var($rehearsal, FILTER_VALIDATE_INT);

        if ($rehearsalId === false || $rehearsalId <= 0) {
            abort(404);
        }

        $run = MigrationRehearsalRun::query()
            ->with([
                'initiatedByUser:id,email',
                'electionCustodianUser:id,email',
                'recoveryRehearsals.initiatedByUser:id,email',
            ])
            ->findOrFail($rehearsalId);

        Gate::forUser($user)->authorize('view', $run);

        $sourceFreeze = MigrationSourceFreeze::query()
            ->with([
                'frozenByUser:id,email',
                'finalDeltaAppliedByUser:id,email',
            ])
            ->where('dataset_id', $run->dataset_id)
            ->first();

        return Inertia::render(
            'staff/migration/rehearsals/show',
            MigrationRehearsalPresenter::showPage($run, $sourceFreeze),
        );
    }
}
