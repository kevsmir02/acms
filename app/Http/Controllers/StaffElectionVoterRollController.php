<?php

namespace App\Http\Controllers;

use App\Actions\Elections\CreateElectionVoterRollVersion;
use App\Actions\Elections\FreezeElectionVoterRollVersion;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Http\Controllers\Concerns\ResolvesElection;
use App\Http\Presenters\ElectionPresenter;
use App\Http\Presenters\ElectionVoterRollPresenter;
use App\Http\Requests\StoreElectionVoterRollVersionRequest;
use App\Models\Election;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollEvent;
use App\Models\ElectionVoterRollVersion;
use App\Models\LegacyIdentityCandidate;
use App\Models\Member;
use App\Support\Elections\ElectionLiveVotingGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffElectionVoterRollController
{
    use ResolvesElection;

    public function show(
        Request $request,
        string $election,
        ElectionLiveVotingGuard $liveVotingGuard,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', Election::class);

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('viewVoterRoll', $electionModel);

        $versions = ElectionVoterRollVersion::query()
            ->where('election_id', $electionModel->id)
            ->with([
                'parentVersion:id,version_number',
                'createdBy:id,email',
                'updatedBy:id,email',
                'frozenBy:id,email',
            ])
            ->withCount([
                'entries as admitted_entries_count' => static function (Builder $builder): void {
                    $builder->where('entry_status', ElectionVoterRollEntryStatus::Admitted->value);
                },
                'entries as held_entries_count' => static function (Builder $builder): void {
                    $builder->where('entry_status', ElectionVoterRollEntryStatus::HeldUnresolved->value);
                },
                'entries as removed_entries_count' => static function (Builder $builder): void {
                    $builder->where('entry_status', ElectionVoterRollEntryStatus::Removed->value);
                },
            ])
            ->orderByDesc('version_number')
            ->get();

        $rawVersion = $request->query('version');
        $requestedVersionNumber = is_string($rawVersion) && ctype_digit($rawVersion)
            ? (int) $rawVersion
            : null;

        $selectedVersion = $requestedVersionNumber !== null
            ? $versions->first(
                static fn (ElectionVoterRollVersion $version): bool => $version->version_number === $requestedVersionNumber,
            )
            : null;

        if ($selectedVersion === null) {
            $selectedVersion = $versions->first(
                static fn (ElectionVoterRollVersion $version): bool => $version->isDraft(),
            )
                ?? $versions->first(
                    static fn (ElectionVoterRollVersion $version): bool => $version->is_current,
                )
                ?? $versions->first();
        }

        $entries = $selectedVersion !== null
            ? ElectionVoterRollEntry::query()
                ->where('election_id', $electionModel->id)
                ->where('election_voter_roll_version_id', $selectedVersion->id)
                ->with([
                    'member' => static function ($query): void {
                        $query->with('classification:id,name')->select([
                            'id',
                            'first_name',
                            'middle_name',
                            'last_name',
                            'pma_number',
                            'membership_classification_id',
                            'membership_classification',
                            'standing',
                        ]);
                    },
                    'legacyIdentityCandidate:id,first_name,middle_name,last_name,legacy_source_record_ref,pma_number',
                    'recordedBy:id,email',
                    'updatedBy:id,email',
                ])
                ->orderBy('id')
                ->get()
            : collect();

        $admittedEntries = $entries
            ->filter(static fn (ElectionVoterRollEntry $entry): bool => $entry->entry_status === ElectionVoterRollEntryStatus::Admitted)
            ->map(static fn (ElectionVoterRollEntry $entry): array => ElectionVoterRollPresenter::entry($entry))
            ->values()
            ->all();

        $heldEntries = $entries
            ->filter(static fn (ElectionVoterRollEntry $entry): bool => $entry->entry_status === ElectionVoterRollEntryStatus::HeldUnresolved)
            ->map(static fn (ElectionVoterRollEntry $entry): array => ElectionVoterRollPresenter::entry($entry))
            ->values()
            ->all();

        $removedEntries = $entries
            ->filter(static fn (ElectionVoterRollEntry $entry): bool => $entry->entry_status === ElectionVoterRollEntryStatus::Removed)
            ->map(static fn (ElectionVoterRollEntry $entry): array => ElectionVoterRollPresenter::entry($entry))
            ->values()
            ->all();

        $rollEvents = ElectionVoterRollEvent::query()
            ->where('election_id', $electionModel->id)
            ->with([
                'actor:id,email',
                'rollVersion:id,version_number',
            ])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(static fn (ElectionVoterRollEvent $event): array => ElectionVoterRollPresenter::event($event))
            ->values()
            ->all();

        $canManageVoterRoll = Gate::forUser($user)->allows('manageVoterRoll', $electionModel);
        $hasDraftVersion = $versions->contains(
            static fn (ElectionVoterRollVersion $version): bool => $version->isDraft(),
        );
        $currentFrozenVersion = $versions->first(
            static fn (ElectionVoterRollVersion $version): bool => $version->is_current && $version->isFrozen(),
        );

        $memberOptions = $canManageVoterRoll
            ? ElectionPresenter::memberOptions(
                Member::query()
                    ->with('classification:id,name')
                    ->select([
                        'id',
                        'first_name',
                        'middle_name',
                        'last_name',
                        'pma_number',
                        'membership_classification_id',
                        'membership_classification',
                        'standing',
                    ])
                    ->orderBy('last_name')
                    ->orderBy('first_name')
                    ->orderBy('middle_name')
                    ->orderBy('id')
                    ->get(),
            )
            : [];

        $legacyCandidateOptions = $canManageVoterRoll
            ? ElectionVoterRollPresenter::legacyCandidateOptions(
                LegacyIdentityCandidate::query()
                    ->whereNull('resolved_member_id')
                    ->orderBy('last_name')
                    ->orderBy('first_name')
                    ->orderBy('id')
                    ->get(),
            )
            : [];

        return Inertia::render('staff/elections/voter-roll', [
            'election' => [
                'id' => (string) $electionModel->id,
                'electionCode' => $electionModel->election_code,
                'title' => $electionModel->title,
                'scopeLabel' => $electionModel->scope_label,
                'authoritySource' => $electionModel->authority_source,
                'authorityReference' => $electionModel->authority_reference,
                'votingOpensAt' => $electionModel->voting_opens_at->utc()->toIso8601String(),
                'votingClosesAt' => $electionModel->voting_closes_at->utc()->toIso8601String(),
                'preparationStatus' => $electionModel->preparation_status->value,
                'preparationStatusLabel' => $electionModel->preparation_status->label(),
                'votingStatus' => $electionModel->voting_status->value,
                'votingStatusLabel' => $electionModel->voting_status->label(),
            ],
            'versions' => $versions
                ->map(static fn (ElectionVoterRollVersion $version): array => ElectionVoterRollPresenter::versionSummary($version))
                ->values()
                ->all(),
            'selectedVersion' => $selectedVersion !== null
                ? ElectionVoterRollPresenter::versionDetail($selectedVersion, $entries)
                : null,
            'admittedEntries' => $admittedEntries,
            'heldEntries' => $heldEntries,
            'removedEntries' => $removedEntries,
            'rollEvents' => $rollEvents,
            'canManageVoterRoll' => $canManageVoterRoll,
            'hasDraftVersion' => $hasDraftVersion,
            'currentFrozenVersionNumber' => $currentFrozenVersion?->version_number,
            'memberOptions' => $memberOptions,
            'legacyCandidateOptions' => $legacyCandidateOptions,
            'admissionBasisOptions' => ElectionVoterRollPresenter::admissionBasisOptions(),
            'holdBasisOptions' => ElectionVoterRollPresenter::holdBasisOptions(),
            'contactChannelStatusOptions' => ElectionVoterRollPresenter::contactChannelStatusOptions(),
            'liveVotingClearance' => $liveVotingGuard->statusSummary(),
        ]);
    }

    public function storeVersion(
        StoreElectionVoterRollVersionRequest $request,
        string $election,
        CreateElectionVoterRollVersion $createVersion,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('manageVoterRoll', $electionModel);

        $version = $createVersion->execute(
            actor: $user,
            election: $electionModel,
            listSource: $request->listSource(),
            authorityReference: $request->authorityReference(),
            changeSummary: $request->changeSummary(),
        );

        return redirect()
            ->route('staff.elections.voter-roll.show', [
                'election' => $electionModel->id,
                'version' => $version->version_number,
            ])
            ->with('status', sprintf(
                'Draft Eligible voter roll version %d created. Previous frozen versions remain preserved.',
                $version->version_number,
            ));
    }

    public function freezeVersion(
        Request $request,
        string $election,
        string $version,
        FreezeElectionVoterRollVersion $freezeVersion,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('manageVoterRoll', $electionModel);

        $versionModel = $this->findVoterRollVersionForElectionOrFail($electionModel, $version);

        $frozen = $freezeVersion->execute(
            actor: $user,
            election: $electionModel,
            version: $versionModel,
        );

        return redirect()
            ->route('staff.elections.voter-roll.show', [
                'election' => $electionModel->id,
                'version' => $frozen->version_number,
            ])
            ->with('status', sprintf(
                'Eligible voter roll version %d frozen as the current authoritative roll. Live voting remains disabled under GATE-01.',
                $frozen->version_number,
            ));
    }
}
