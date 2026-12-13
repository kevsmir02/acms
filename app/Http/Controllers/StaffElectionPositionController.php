<?php

namespace App\Http\Controllers;

use App\Actions\Elections\AddElectionPosition;
use App\Actions\Elections\DeactivateElectionPosition;
use App\Actions\Elections\UpdateElectionPosition;
use App\Http\Controllers\Concerns\ResolvesElection;
use App\Http\Requests\DeactivateElectionPositionRequest;
use App\Http\Requests\StoreElectionPositionRequest;
use App\Http\Requests\UpdateElectionPositionRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class StaffElectionPositionController
{
    use ResolvesElection;

    public function store(
        StoreElectionPositionRequest $request,
        string $election,
        AddElectionPosition $addPosition,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('manageSetup', $electionModel);

        $addPosition->execute(
            actor: $user,
            election: $electionModel,
            title: $request->positionTitle(),
            seatCount: $request->seatCount(),
            sortOrder: $request->sortOrder(),
            authorityReference: $request->authorityReference(),
        );

        return redirect()
            ->route('staff.elections.show', ['election' => $electionModel->id])
            ->with('status', 'Approved position added to election setup.');
    }

    public function update(
        UpdateElectionPositionRequest $request,
        string $election,
        string $position,
        UpdateElectionPosition $updatePosition,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('manageSetup', $electionModel);

        $positionModel = $this->findPositionForElectionOrFail($electionModel, $position);

        $updatePosition->execute(
            actor: $user,
            election: $electionModel,
            position: $positionModel,
            title: $request->positionTitle(),
            seatCount: $request->seatCount(),
            sortOrder: $request->sortOrder(),
            authorityReference: $request->authorityReference(),
            changeReason: $request->changeReason(),
        );

        return redirect()
            ->route('staff.elections.show', ['election' => $electionModel->id])
            ->with('status', 'Approved position updated and recorded in the audit trail.');
    }

    public function deactivate(
        DeactivateElectionPositionRequest $request,
        string $election,
        string $position,
        DeactivateElectionPosition $deactivatePosition,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('manageSetup', $electionModel);

        $positionModel = $this->findPositionForElectionOrFail($electionModel, $position);

        $deactivatePosition->execute(
            actor: $user,
            election: $electionModel,
            position: $positionModel,
            authorityReference: $request->authorityReference(),
            changeReason: $request->changeReason(),
        );

        return redirect()
            ->route('staff.elections.show', ['election' => $electionModel->id])
            ->with('status', 'Position deactivated and recorded in the audit trail.');
    }
}
