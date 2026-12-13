<?php

namespace App\Http\Controllers;

use App\Actions\Elections\CertifyElectionResult;
use App\Actions\Elections\OpenElectionCertificationHold;
use App\Actions\Elections\ResolveElectionCertificationHold;
use App\Actions\Elections\SupersedeCertifiedElectionResult;
use App\Http\Controllers\Concerns\ResolvesElection;
use App\Http\Requests\CertifyElectionResultRequest;
use App\Http\Requests\OpenElectionCertificationHoldRequest;
use App\Http\Requests\ResolveElectionCertificationHoldRequest;
use App\Http\Requests\SupersedeCertifiedElectionResultRequest;
use App\Models\CertifiedElectionResult;
use App\Models\Election;
use App\Models\ElectionCertificationHold;
use App\Queries\Elections\ElectionCertificationHandoffQuery;
use App\Queries\Elections\ElectionCertificationWorkspaceQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffElectionCertificationController
{
    use ResolvesElection;

    public function show(
        Request $request,
        string $election,
        ElectionCertificationWorkspaceQuery $query,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('certifyResults', Election::class);

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('certifyResults', $electionModel);

        return Inertia::render(
            'staff/elections/certification',
            $query->execute($electionModel),
        );
    }

    public function certify(
        CertifyElectionResultRequest $request,
        string $election,
        CertifyElectionResult $certifyElectionResult,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('certifyResults', Election::class);

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('certifyResults', $electionModel);

        $outcome = $certifyElectionResult->execute(
            actor: $user,
            election: $electionModel,
            authorityReference: $request->authorityReference(),
            certificationNotes: $request->certificationNotes(),
            idempotencyKey: $request->idempotencyKey(),
        );

        $message = $outcome->wasReplay
            ? sprintf(
                'Duplicate certification confirmation matched existing immutable result v%d (SHA-256 verified).',
                $outcome->result->version_number,
            )
            : sprintf(
                'Official election result v%d certified and preserved as an immutable record.',
                $outcome->result->version_number,
            );

        return redirect()
            ->route('staff.elections.certification.show', ['election' => $electionModel->id])
            ->with('status', $message);
    }

    public function openHold(
        OpenElectionCertificationHoldRequest $request,
        string $election,
        OpenElectionCertificationHold $openHold,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('certifyResults', Election::class);

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('certifyResults', $electionModel);

        $openHold->execute(
            actor: $user,
            election: $electionModel,
            holdType: $request->holdType(),
            positionId: $request->positionId(),
            title: $request->holdTitle(),
            summary: $request->holdSummary(),
            authorityReference: $request->authorityReference(),
        );

        return redirect()
            ->route('staff.elections.certification.show', ['election' => $electionModel->id])
            ->with('status', 'Certification hold recorded. Result certification is blocked until external COMELEC adjudication is recorded.');
    }

    public function resolveHold(
        ResolveElectionCertificationHoldRequest $request,
        string $election,
        string $hold,
        ResolveElectionCertificationHold $resolveHold,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('certifyResults', Election::class);

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('certifyResults', $electionModel);

        $holdModel = $this->findHoldOrFail($electionModel, $hold);

        $resolveHold->execute(
            actor: $user,
            election: $electionModel,
            hold: $holdModel,
            adjudicationAuthorityReference: $request->adjudicationAuthorityReference(),
            adjudicationDisposition: $request->adjudicationDisposition(),
        );

        return redirect()
            ->route('staff.elections.certification.show', ['election' => $electionModel->id])
            ->with('status', 'Certification hold resolved with external COMELEC adjudication disposition.');
    }

    public function supersede(
        SupersedeCertifiedElectionResultRequest $request,
        string $election,
        string $certifiedResult,
        SupersedeCertifiedElectionResult $supersedeCertifiedElectionResult,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('certifyResults', Election::class);

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('certifyResults', $electionModel);

        $targetResult = $this->findCertifiedResultOrFail($electionModel, $certifiedResult);

        $outcome = $supersedeCertifiedElectionResult->execute(
            actor: $user,
            election: $electionModel,
            targetResult: $targetResult,
            authorityReference: $request->authorityReference(),
            supersessionAuthorityReference: $request->supersessionAuthorityReference(),
            supersessionReason: $request->supersessionReason(),
            certificationNotes: $request->certificationNotes(),
            idempotencyKey: $request->idempotencyKey(),
        );

        $message = $outcome->wasReplay
            ? sprintf(
                'Duplicate supersession confirmation matched existing immutable result v%d (superseding v%d).',
                $outcome->result->version_number,
                $targetResult->version_number,
            )
            : sprintf(
                'Official election result v%d recorded, superseding v%d while preserving v%d verbatim.',
                $outcome->result->version_number,
                $targetResult->version_number,
                $targetResult->version_number,
            );

        return redirect()
            ->route('staff.elections.certification.show', ['election' => $electionModel->id])
            ->with('status', $message);
    }

    public function handoff(
        Request $request,
        string $election,
        string $certifiedResult,
        ElectionCertificationHandoffQuery $query,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('certifyResults', Election::class);

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('certifyResults', $electionModel);

        $resultModel = $this->findCertifiedResultOrFail($electionModel, $certifiedResult);

        return Inertia::render(
            'staff/elections/certification-handoff',
            $query->execute($electionModel, $resultModel),
        );
    }

    private function findCertifiedResultOrFail(Election $election, string $certifiedResult): CertifiedElectionResult
    {
        if (! ctype_digit($certifiedResult)) {
            abort(404);
        }

        /** @var CertifiedElectionResult|null $found */
        $found = CertifiedElectionResult::query()
            ->where('election_id', $election->id)
            ->whereKey((int) $certifiedResult)
            ->first();

        if (! $found instanceof CertifiedElectionResult) {
            abort(404);
        }

        return $found;
    }

    private function findHoldOrFail(Election $election, string $hold): ElectionCertificationHold
    {
        if (! ctype_digit($hold)) {
            abort(404);
        }

        /** @var ElectionCertificationHold|null $found */
        $found = ElectionCertificationHold::query()
            ->where('election_id', $election->id)
            ->whereKey((int) $hold)
            ->first();

        if (! $found instanceof ElectionCertificationHold) {
            abort(404);
        }

        return $found;
    }
}
