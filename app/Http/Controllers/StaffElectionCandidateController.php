<?php

namespace App\Http\Controllers;

use App\Actions\Elections\AddElectionCandidate;
use App\Actions\Elections\ReplaceElectionCandidate;
use App\Actions\Elections\WithdrawElectionCandidate;
use App\Http\Controllers\Concerns\ResolvesElection;
use App\Http\Requests\ReplaceElectionCandidateRequest;
use App\Http\Requests\StoreElectionCandidateRequest;
use App\Http\Requests\WithdrawElectionCandidateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class StaffElectionCandidateController
{
    use ResolvesElection;

    public function store(
        StoreElectionCandidateRequest $request,
        string $election,
        AddElectionCandidate $addCandidate,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('manageSetup', $electionModel);

        $addCandidate->execute(
            actor: $user,
            election: $electionModel,
            positionId: $request->positionId(),
            memberId: $request->memberId(),
            displayName: $request->displayName(),
            candidateCode: $request->candidateCode(),
            sortOrder: $request->sortOrder(),
            approvalSource: $request->approvalSource(),
            approvalReference: $request->approvalReference(),
            biography: $request->biography(),
            photo: $request->photoFile(),
        );

        return redirect()
            ->route('staff.elections.show', ['election' => $electionModel->id])
            ->with('status', 'Approved candidate added to election slate.');
    }

    public function replace(
        ReplaceElectionCandidateRequest $request,
        string $election,
        string $candidate,
        ReplaceElectionCandidate $replaceCandidate,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('manageSetup', $electionModel);

        $candidateModel = $this->findCandidateForElectionOrFail($electionModel, $candidate);

        $replaceCandidate->execute(
            actor: $user,
            election: $electionModel,
            candidate: $candidateModel,
            memberId: $request->memberId(),
            displayName: $request->displayName(),
            candidateCode: $request->candidateCode(),
            approvalSource: $request->approvalSource(),
            authorityReference: $request->authorityReference(),
            changeReason: $request->changeReason(),
        );

        return redirect()
            ->route('staff.elections.show', ['election' => $electionModel->id])
            ->with('status', 'Authorized candidate replacement recorded in the approved slate and audit trail.');
    }

    public function withdraw(
        WithdrawElectionCandidateRequest $request,
        string $election,
        string $candidate,
        WithdrawElectionCandidate $withdrawCandidate,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('manageSetup', $electionModel);

        $candidateModel = $this->findCandidateForElectionOrFail($electionModel, $candidate);

        $withdrawCandidate->execute(
            actor: $user,
            election: $electionModel,
            candidate: $candidateModel,
            authorityReference: $request->authorityReference(),
            changeReason: $request->changeReason(),
        );

        return redirect()
            ->route('staff.elections.show', ['election' => $electionModel->id])
            ->with('status', 'Candidate withdrawn from the approved slate and recorded in the audit trail.');
    }
}
