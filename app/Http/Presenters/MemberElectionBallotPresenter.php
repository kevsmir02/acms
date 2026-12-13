<?php

namespace App\Http\Presenters;

use App\Enums\ElectionCandidateStatus;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\ElectionVoterParticipation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class MemberElectionBallotPresenter
{
    /**
     * @param  array{
     *     eligible: bool,
     *     liveVotingEnabled: bool,
     *     holdReference: string,
     *     currentVersionNumber: int|null,
     *     entryStatus: string|null,
     *     admissionBasis: string|null,
     *     reason: string
     * }  $eligibility
     * @return array<string, mixed>
     */
    public static function electionListItem(
        Election $election,
        array $eligibility,
        ?ElectionVoterParticipation $participation,
        bool $rehearsalAllowed,
        CarbonImmutable $now,
    ): array {
        $window = self::windowSummary($election, $now);

        return [
            'id' => (string) $election->id,
            'electionCode' => $election->election_code,
            'title' => $election->title,
            'scopeLabel' => $election->scope_label,
            'isSyntheticRehearsal' => $election->is_synthetic_rehearsal,
            'rehearsalAllowed' => $rehearsalAllowed,
            'preparationStatus' => $election->preparation_status->value,
            'preparationStatusLabel' => $election->preparation_status->label(),
            'votingStatus' => $election->voting_status->value,
            'votingStatusLabel' => $election->voting_status->label(),
            'ballotMinSelections' => $election->ballot_min_selections,
            'ballotMaxSelections' => $election->ballot_max_selections,
            'window' => $window,
            'eligibility' => [
                'eligible' => $eligibility['eligible'],
                'currentVersionNumber' => $eligibility['currentVersionNumber'],
                'entryStatus' => $eligibility['entryStatus'],
                'reason' => $eligibility['reason'],
            ],
            'participation' => self::participationReceipt($participation),
        ];
    }

    /**
     * @return array{
     *     state: string,
     *     stateLabel: string,
     *     opensAt: string,
     *     closesAt: string
     * }
     */
    public static function windowSummary(Election $election, CarbonImmutable $now): array
    {
        if ($now->lessThan($election->voting_opens_at)) {
            $state = 'before_open';
            $stateLabel = 'Not yet open';
        } elseif ($now->greaterThan($election->voting_closes_at)) {
            $state = 'closed';
            $stateLabel = 'Window closed';
        } else {
            $state = 'open';
            $stateLabel = 'Window open';
        }

        return [
            'state' => $state,
            'stateLabel' => $stateLabel,
            'opensAt' => $election->voting_opens_at->utc()->toIso8601String(),
            'closesAt' => $election->voting_closes_at->utc()->toIso8601String(),
        ];
    }

    /**
     * @return array{
     *     receiptReference: string,
     *     confirmedAt: string,
     *     voterRollVersionNumber: int|null
     * }|null
     */
    public static function participationReceipt(?ElectionVoterParticipation $participation): ?array
    {
        if (! $participation instanceof ElectionVoterParticipation) {
            return null;
        }

        return [
            'receiptReference' => $participation->receipt_reference,
            'confirmedAt' => $participation->confirmed_at->utc()->toIso8601String(),
            'voterRollVersionNumber' => $participation->voterRollVersion?->version_number,
        ];
    }

    /**
     * @param  Collection<int, ElectionPosition>  $positions
     * @param  Collection<int, ElectionCandidate>  $candidates
     * @return list<array<string, mixed>>
     */
    public static function ballotPositions(Collection $positions, Collection $candidates): array
    {
        $activeCandidatesByPosition = $candidates
            ->filter(static fn (ElectionCandidate $candidate): bool => $candidate->status === ElectionCandidateStatus::Active)
            ->groupBy('election_position_id');

        return array_values(
            $positions
                ->filter(static fn (ElectionPosition $position): bool => $position->is_active)
                ->map(static function (ElectionPosition $position) use ($activeCandidatesByPosition): array {
                    $positionCandidates = $activeCandidatesByPosition->get($position->id, collect());

                    return [
                        'id' => (string) $position->id,
                        'title' => $position->title,
                        'seatCount' => $position->seat_count,
                        'sortOrder' => $position->sort_order,
                        'candidates' => array_values(
                            $positionCandidates
                                ->map(static fn (ElectionCandidate $candidate): array => [
                                    'id' => (string) $candidate->id,
                                    'displayName' => $candidate->display_name,
                                    'candidateCode' => $candidate->candidate_code,
                                    'biography' => $candidate->biography,
                                    'photoUrl' => $candidate->hasPhoto()
                                        ? route('elections.candidates.photo.show', [
                                            'election' => $candidate->election_id,
                                            'candidate' => $candidate->id,
                                        ])
                                        : null,
                                ])
                                ->all(),
                        ),
                    ];
                })
                ->all(),
        );
    }
}
