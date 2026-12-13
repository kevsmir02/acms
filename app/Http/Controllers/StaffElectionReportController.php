<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesElection;
use App\Models\Election;
use App\Queries\Elections\ElectionAggregateCountQuery;
use App\Queries\Elections\ElectionParticipationReportQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffElectionReportController
{
    use ResolvesElection;

    public function participation(
        Request $request,
        string $election,
        ElectionParticipationReportQuery $query,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewParticipation', Election::class);

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('viewParticipation', $electionModel);

        return Inertia::render(
            'staff/elections/participation',
            $query->execute($electionModel),
        );
    }

    public function counts(
        Request $request,
        string $election,
        ElectionAggregateCountQuery $query,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewCounts', Election::class);

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('viewCounts', $electionModel);

        $canViewInterimCounts = Gate::forUser($user)->allows('viewInterimCounts', $electionModel);

        return Inertia::render(
            'staff/elections/counts',
            $query->execute(
                election: $electionModel,
                canViewInterimCounts: $canViewInterimCounts,
                isFilingView: false,
            ),
        );
    }

    public function filing(
        Request $request,
        string $election,
        ElectionAggregateCountQuery $query,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewCounts', Election::class);

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('viewCounts', $electionModel);

        $nowUtc = CarbonImmutable::now('UTC');
        $isClosed = $nowUtc->greaterThan($electionModel->voting_closes_at->utc());
        $canViewInterimCounts = Gate::forUser($user)->allows('viewInterimCounts', $electionModel);

        if (! $isClosed && ! $canViewInterimCounts) {
            abort(
                403,
                'Interim aggregate count filing is suppressed while the voting window is not closed unless expressly authorized.',
            );
        }

        return Inertia::render(
            'staff/elections/counts-filing',
            $query->execute(
                election: $electionModel,
                canViewInterimCounts: $canViewInterimCounts,
                isFilingView: true,
                asOfUtc: $nowUtc,
            ),
        );
    }
}
