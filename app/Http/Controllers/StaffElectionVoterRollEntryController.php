<?php

namespace App\Http\Controllers;

use App\Actions\Elections\AddElectionVoterRollEntry;
use App\Actions\Elections\DiscardDraftVoterRollEntry;
use App\Actions\Elections\RemoveElectionVoterRollEntry;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Http\Controllers\Concerns\ResolvesElection;
use App\Http\Requests\DiscardDraftVoterRollEntryRequest;
use App\Http\Requests\RemoveElectionVoterRollEntryRequest;
use App\Http\Requests\StoreElectionVoterRollEntryRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class StaffElectionVoterRollEntryController
{
    use ResolvesElection;

    public function store(
        StoreElectionVoterRollEntryRequest $request,
        string $election,
        string $version,
        AddElectionVoterRollEntry $addEntry,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('manageVoterRoll', $electionModel);

        $versionModel = $this->findVoterRollVersionForElectionOrFail($electionModel, $version);

        $entry = $addEntry->execute(
            actor: $user,
            election: $electionModel,
            version: $versionModel,
            entryStatus: $request->entryStatus(),
            admissionBasis: $request->admissionBasis(),
            memberId: $request->memberId(),
            legacyIdentityCandidateId: $request->legacyIdentityCandidateId(),
            sourceReference: $request->sourceReference(),
            authorityReference: $request->authorityReference(),
            contactChannelStatus: $request->contactChannelStatus(),
            unresolvedIdentityLabel: $request->unresolvedIdentityLabel(),
            unresolvedIdentifierReference: $request->unresolvedIdentifierReference(),
            exceptionEvidence: $request->exceptionEvidence(),
            exceptionAuthorityReference: $request->exceptionAuthorityReference(),
            changeReason: $request->changeReason(),
        );

        $message = $entry->entry_status === ElectionVoterRollEntryStatus::Admitted
            ? 'Approved voter admitted to draft roll version.'
            : 'Unresolved entry preserved as held without granting voting access.';

        return redirect()
            ->route('staff.elections.voter-roll.show', [
                'election' => $electionModel->id,
                'version' => $versionModel->version_number,
            ])
            ->with('status', $message);
    }

    public function remove(
        RemoveElectionVoterRollEntryRequest $request,
        string $election,
        string $version,
        string $entry,
        RemoveElectionVoterRollEntry $removeEntry,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('manageVoterRoll', $electionModel);

        $versionModel = $this->findVoterRollVersionForElectionOrFail($electionModel, $version);
        $entryModel = $this->findVoterRollEntryForVersionOrFail($electionModel, $versionModel, $entry);

        $removeEntry->execute(
            actor: $user,
            election: $electionModel,
            version: $versionModel,
            entry: $entryModel,
            authorityReference: $request->authorityReference(),
            changeReason: $request->changeReason(),
        );

        return redirect()
            ->route('staff.elections.voter-roll.show', [
                'election' => $electionModel->id,
                'version' => $versionModel->version_number,
            ])
            ->with('status', 'Voter marked as removed on this draft roll version without altering previous frozen versions.');
    }

    public function destroy(
        DiscardDraftVoterRollEntryRequest $request,
        string $election,
        string $version,
        string $entry,
        DiscardDraftVoterRollEntry $discardEntry,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('manageVoterRoll', $electionModel);

        $versionModel = $this->findVoterRollVersionForElectionOrFail($electionModel, $version);
        $entryModel = $this->findVoterRollEntryForVersionOrFail($electionModel, $versionModel, $entry);

        $discardEntry->execute(
            actor: $user,
            election: $electionModel,
            version: $versionModel,
            entry: $entryModel,
            authorityReference: $request->authorityReference(),
            changeReason: $request->changeReason(),
        );

        return redirect()
            ->route('staff.elections.voter-roll.show', [
                'election' => $electionModel->id,
                'version' => $versionModel->version_number,
            ])
            ->with('status', 'Draft roll entry discarded and logged in the voter roll audit trail.');
    }
}
