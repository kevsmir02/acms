<?php

namespace App\Http\Controllers;

use App\Actions\Elections\ConfirmPrivateBallot;
use App\Enums\ElectionPreparationStatus;
use App\Enums\MemberStanding;
use App\Http\Controllers\Concerns\ResolvesElection;
use App\Http\Presenters\MemberElectionBallotPresenter;
use App\Http\Requests\ConfirmPrivateBallotRequest;
use App\Models\Election;
use App\Models\ElectionVoterParticipation;
use App\Models\Member;
use App\Support\Elections\ElectionLiveVotingGuard;
use App\Support\Elections\ElectionSyntheticBallotRehearsalGuard;
use App\Support\Elections\ElectionVoterRollEligibilityLookup;
use App\Support\Elections\SessionBallotConfirmationStore;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MemberElectionBallotController
{
    use ResolvesElection;

    public function index(
        Request $request,
        ElectionLiveVotingGuard $liveVotingGuard,
        ElectionSyntheticBallotRehearsalGuard $rehearsalGuard,
        ElectionVoterRollEligibilityLookup $eligibilityLookup,
    ): Response {
        $user = $request->user();
        $member = $user?->member;

        if ($user === null || ! $member instanceof Member) {
            abort(403);
        }

        Gate::forUser($user)->authorize('accessBallotPortal', $member);

        $now = CarbonImmutable::now('UTC');

        $elections = Election::query()
            ->where('preparation_status', ElectionPreparationStatus::Prepared->value)
            ->orderByDesc('voting_opens_at')
            ->orderByDesc('id')
            ->get();

        $participationsByElection = ElectionVoterParticipation::query()
            ->with('voterRollVersion:id,version_number')
            ->where('member_id', $member->id)
            ->whereIn('election_id', $elections->pluck('id'))
            ->get()
            ->keyBy('election_id');

        $items = $elections
            ->map(static function (Election $election) use (
                $member,
                $eligibilityLookup,
                $participationsByElection,
                $rehearsalGuard,
                $now,
            ): array {
                $eligibility = $eligibilityLookup->evaluateMember($election, $member);
                $participation = $participationsByElection->get($election->id);

                return MemberElectionBallotPresenter::electionListItem(
                    election: $election,
                    eligibility: $eligibility,
                    participation: $participation instanceof ElectionVoterParticipation ? $participation : null,
                    rehearsalAllowed: $rehearsalGuard->allowsSyntheticRehearsalForElection($election),
                    now: $now,
                );
            })
            ->values()
            ->all();

        return Inertia::render('member/elections/index', [
            'member' => [
                'id' => (string) $member->id,
                'fullName' => $member->fullName(),
                'standing' => $member->standing->value,
                'standingLabel' => $member->standing->label(),
            ],
            'elections' => $items,
            'liveVotingClearance' => $liveVotingGuard->statusSummary(),
            'rehearsalEnvironmentEnabled' => $rehearsalGuard->isEnvironmentRehearsalEnabled(),
        ]);
    }

    public function show(
        Request $request,
        string $election,
        ElectionLiveVotingGuard $liveVotingGuard,
        ElectionSyntheticBallotRehearsalGuard $rehearsalGuard,
        ElectionVoterRollEligibilityLookup $eligibilityLookup,
        SessionBallotConfirmationStore $sessionConfirmationStore,
    ): Response {
        $user = $request->user();
        $member = $user?->member;

        if ($user === null || ! $member instanceof Member) {
            abort(403);
        }

        Gate::forUser($user)->authorize('accessBallotPortal', $member);

        $electionModel = $this->findElectionOrFail($election);
        $now = CarbonImmutable::now('UTC');

        $participation = ElectionVoterParticipation::query()
            ->with('voterRollVersion:id,version_number')
            ->where('election_id', $electionModel->id)
            ->where('member_id', $member->id)
            ->first();

        $rehearsalAllowed = $rehearsalGuard->allowsSyntheticRehearsalForElection($electionModel);
        $window = MemberElectionBallotPresenter::windowSummary($electionModel, $now);
        $eligibility = $eligibilityLookup->evaluateMember($electionModel, $member);

        $denialReason = null;

        if ($participation === null) {
            if (! $rehearsalAllowed) {
                $denialReason = 'Ballot access is unavailable. Live voting remains disabled under GATE-01 and this election is not open for isolated synthetic rehearsal.';
            } elseif (! $electionModel->isPrepared()) {
                $denialReason = 'This election is not currently marked prepared for ballot confirmation.';
            } elseif ($member->standing !== MemberStanding::Active) {
                $denialReason = 'Only active Member records may confirm a private ballot.';
            } elseif (! $eligibility['eligible']) {
                $denialReason = $eligibility['reason'];
            } elseif ($window['state'] === 'before_open') {
                $denialReason = 'The voting window has not opened yet.';
            } elseif ($window['state'] === 'closed') {
                $denialReason = 'The voting window has closed. Late submissions are not accepted under GATE-01.';
            }
        }

        $canSubmitBallot = $participation === null && $denialReason === null;
        $positions = [];

        if ($canSubmitBallot) {
            $electionModel->load([
                'positions',
                'candidates',
            ]);

            $positions = MemberElectionBallotPresenter::ballotPositions(
                $electionModel->positions,
                $electionModel->candidates,
            );
        }

        return Inertia::render('member/elections/ballot', [
            'member' => [
                'id' => (string) $member->id,
                'fullName' => $member->fullName(),
                'standing' => $member->standing->value,
                'standingLabel' => $member->standing->label(),
            ],
            'election' => [
                'id' => (string) $electionModel->id,
                'electionCode' => $electionModel->election_code,
                'title' => $electionModel->title,
                'scopeLabel' => $electionModel->scope_label,
                'isSyntheticRehearsal' => $electionModel->is_synthetic_rehearsal,
                'rehearsalAllowed' => $rehearsalAllowed,
                'preparationStatus' => $electionModel->preparation_status->value,
                'preparationStatusLabel' => $electionModel->preparation_status->label(),
                'votingStatus' => $electionModel->voting_status->value,
                'votingStatusLabel' => $electionModel->voting_status->label(),
                'ballotMinSelections' => $electionModel->ballot_min_selections,
                'ballotMaxSelections' => $electionModel->ballot_max_selections,
            ],
            'window' => $window,
            'eligibility' => [
                'eligible' => $eligibility['eligible'],
                'currentVersionNumber' => $eligibility['currentVersionNumber'],
                'entryStatus' => $eligibility['entryStatus'],
                'reason' => $eligibility['reason'],
            ],
            'participation' => MemberElectionBallotPresenter::participationReceipt($participation),
            'acceptedSelectionSummary' => $sessionConfirmationStore->retrieveForParticipation(
                request: $request,
                user: $user,
                member: $member,
                election: $electionModel,
                participation: $participation,
            ),
            'canSubmitBallot' => $canSubmitBallot,
            'denialReason' => $denialReason,
            'positions' => $positions,
            'liveVotingClearance' => $liveVotingGuard->statusSummary(),
        ]);
    }

    public function confirm(
        ConfirmPrivateBallotRequest $request,
        string $election,
        ConfirmPrivateBallot $confirmPrivateBallot,
        SessionBallotConfirmationStore $sessionConfirmationStore,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $electionModel = $this->findElectionOrFail($election);

        $result = $confirmPrivateBallot->execute(
            actor: $user,
            election: $electionModel,
            candidateIds: $request->candidateIds(),
            idempotencyKey: $request->idempotencyKey(),
            expectedWindowOpensAt: $request->expectedWindowOpensAt(),
            expectedWindowClosesAt: $request->expectedWindowClosesAt(),
        );

        $sessionConfirmationStore->store(
            request: $request,
            user: $user,
            election: $electionModel,
            result: $result,
        );

        $statusMessage = $result->wasReplay
            ? 'Your private ballot confirmation was already recorded. Your original participation receipt is shown below.'
            : 'Your private ballot has been confirmed and recorded separately from your identity.';

        return redirect()
            ->route('member.elections.ballot.show', ['election' => $electionModel->id])
            ->with('status', $statusMessage);
    }
}
