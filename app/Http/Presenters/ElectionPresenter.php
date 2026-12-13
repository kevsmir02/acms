<?php

namespace App\Http\Presenters;

use App\Enums\ElectionCandidateStatus;
use App\Enums\ElectionPreparationStatus;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\ElectionSetupEvent;
use App\Models\Member;
use App\Support\Elections\ElectionWindowParser;
use Illuminate\Support\Collection;

class ElectionPresenter
{
    /**
     * @return list<array{value: string, label: string}>
     */
    public static function preparationStatusOptions(): array
    {
        return array_map(
            static fn (ElectionPreparationStatus $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
            ],
            ElectionPreparationStatus::cases(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function summaryRow(Election $election): array
    {
        $currentRoll = $election->relationLoaded('currentVoterRollVersion')
            ? $election->currentVoterRollVersion
            : null;
        $draftRoll = $election->relationLoaded('draftVoterRollVersion')
            ? $election->draftVoterRollVersion
            : null;
        $currentSnapshot = $currentRoll?->effective_changes_snapshot;

        return [
            'id' => (string) $election->id,
            'electionCode' => $election->election_code,
            'title' => $election->title,
            'scopeLabel' => $election->scope_label,
            'electionYear' => $election->manilaYear(),
            'authoritySource' => $election->authority_source,
            'authorityReference' => $election->authority_reference,
            'votingOpensAt' => $election->voting_opens_at->utc()->toIso8601String(),
            'votingClosesAt' => $election->voting_closes_at->utc()->toIso8601String(),
            'preparationStatus' => $election->preparation_status->value,
            'preparationStatusLabel' => $election->preparation_status->label(),
            'votingStatus' => $election->voting_status->value,
            'votingStatusLabel' => $election->voting_status->label(),
            'activePositionsCount' => (int) ($election->getAttribute('active_positions_count') ?? 0),
            'activeCandidatesCount' => (int) ($election->getAttribute('active_candidates_count') ?? 0),
            'currentRollVersionNumber' => $currentRoll?->version_number,
            'currentRollAdmittedCount' => is_array($currentSnapshot) ? (int) ($currentSnapshot['admitted_count'] ?? 0) : 0,
            'draftRollVersionNumber' => $draftRoll?->version_number,
            'updatedAt' => $election->updated_at->utc()->toIso8601String(),
            'updatedByEmail' => $election->updatedBy?->email,
        ];
    }

    /**
     * @param  Collection<int, ElectionPosition>  $positions
     * @param  Collection<int, ElectionCandidate>  $candidates
     * @return array<string, mixed>
     */
    public static function detail(
        Election $election,
        Collection $positions,
        Collection $candidates,
        ElectionWindowParser $windowParser,
    ): array {
        $activePositions = $positions->filter(static fn (ElectionPosition $position): bool => $position->is_active);
        $activeCandidateCountsByPosition = $candidates
            ->filter(static fn (ElectionCandidate $candidate): bool => $candidate->status === ElectionCandidateStatus::Active)
            ->groupBy('election_position_id')
            ->map(static fn (Collection $group): int => $group->count());

        $missingPositions = [];
        foreach ($activePositions as $position) {
            if (($activeCandidateCountsByPosition[$position->id] ?? 0) < 1) {
                $missingPositions[] = $position->title;
            }
        }

        $windowValid = $election->voting_closes_at->greaterThan($election->voting_opens_at);
        $hasActivePositions = $activePositions->isNotEmpty();
        $everyPositionHasCandidates = $hasActivePositions && $missingPositions === [];

        return [
            'id' => (string) $election->id,
            'electionCode' => $election->election_code,
            'title' => $election->title,
            'scopeLabel' => $election->scope_label,
            'electionYear' => $election->manilaYear(),
            'authoritySource' => $election->authority_source,
            'authorityReference' => $election->authority_reference,
            'setupNotes' => $election->setup_notes,
            'votingOpensAt' => $election->voting_opens_at->utc()->toIso8601String(),
            'votingClosesAt' => $election->voting_closes_at->utc()->toIso8601String(),
            'votingOpensAtManilaInput' => $windowParser->formatForManilaInput($election->voting_opens_at),
            'votingClosesAtManilaInput' => $windowParser->formatForManilaInput($election->voting_closes_at),
            'preparationStatus' => $election->preparation_status->value,
            'preparationStatusLabel' => $election->preparation_status->label(),
            'votingStatus' => $election->voting_status->value,
            'votingStatusLabel' => $election->voting_status->label(),
            'isSyntheticRehearsal' => $election->is_synthetic_rehearsal,
            'ballotMinSelections' => $election->ballot_min_selections,
            'ballotMaxSelections' => $election->ballot_max_selections,
            'interimCountsAuthorized' => $election->interim_counts_authorized,
            'interimCountsAuthorityReference' => $election->interim_counts_authority_reference,
            'preparedAt' => $election->prepared_at?->utc()->toIso8601String(),
            'preparedByEmail' => $election->preparedBy?->email,
            'createdAt' => $election->created_at->utc()->toIso8601String(),
            'createdByEmail' => $election->createdBy?->email,
            'updatedAt' => $election->updated_at->utc()->toIso8601String(),
            'updatedByEmail' => $election->updatedBy?->email,
            'readiness' => [
                'canMarkPrepared' => $election->isDraft() && $windowValid && $hasActivePositions && $everyPositionHasCandidates,
                'windowValid' => $windowValid,
                'hasActivePositions' => $hasActivePositions,
                'everyPositionHasCandidates' => $everyPositionHasCandidates,
                'positionsMissingCandidates' => $missingPositions,
                'activePositionCount' => $activePositions->count(),
                'totalSeatCount' => (int) $activePositions->sum('seat_count'),
                'activeCandidateCount' => $candidates
                    ->filter(static fn (ElectionCandidate $candidate): bool => $candidate->status === ElectionCandidateStatus::Active)
                    ->count(),
            ],
        ];
    }

    /**
     * @param  Collection<int, ElectionCandidate>  $candidates
     * @return array<string, mixed>
     */
    public static function position(ElectionPosition $position, Collection $candidates): array
    {
        $positionCandidates = $candidates->where('election_position_id', $position->id);

        return [
            'id' => (string) $position->id,
            'title' => $position->title,
            'seatCount' => $position->seat_count,
            'sortOrder' => $position->sort_order,
            'authorityReference' => $position->authority_reference,
            'isActive' => $position->is_active,
            'deactivatedAt' => $position->deactivated_at?->utc()->toIso8601String(),
            'activeCandidateCount' => $positionCandidates
                ->filter(static fn (ElectionCandidate $candidate): bool => $candidate->status === ElectionCandidateStatus::Active)
                ->count(),
            'totalCandidateCount' => $positionCandidates->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function candidate(ElectionCandidate $candidate): array
    {
        return [
            'id' => (string) $candidate->id,
            'positionId' => (string) $candidate->election_position_id,
            'positionTitle' => $candidate->position->title ?? 'Unknown position',
            'memberId' => $candidate->member_id !== null ? (string) $candidate->member_id : null,
            'memberFullName' => $candidate->member?->fullName(),
            'memberPmaNumber' => $candidate->member?->pma_number,
            'displayName' => $candidate->display_name,
            'candidateCode' => $candidate->candidate_code,
            'biography' => $candidate->biography,
            'photoUrl' => $candidate->hasPhoto()
                ? route('elections.candidates.photo.show', [
                    'election' => $candidate->election_id,
                    'candidate' => $candidate->id,
                ])
                : null,
            'status' => $candidate->status->value,
            'statusLabel' => $candidate->status->label(),
            'replacedByCandidateId' => $candidate->replaced_by_candidate_id !== null
                ? (string) $candidate->replaced_by_candidate_id
                : null,
            'replacedByDisplayName' => $candidate->replacedByCandidate?->display_name,
            'sortOrder' => $candidate->sort_order,
            'approvalSource' => $candidate->approval_source,
            'approvalReference' => $candidate->approval_reference,
            'statusChangedAt' => $candidate->status_changed_at?->utc()->toIso8601String(),
            'statusChangeReason' => $candidate->status_change_reason,
            'statusChangeAuthorityReference' => $candidate->status_change_authority_reference,
            'createdAt' => $candidate->created_at->utc()->toIso8601String(),
            'createdByEmail' => $candidate->createdBy?->email,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function setupEvent(ElectionSetupEvent $event): array
    {
        return [
            'id' => (string) $event->id,
            'eventType' => $event->event_type->value,
            'eventTypeLabel' => $event->event_type->label(),
            'subjectType' => $event->subject_type,
            'subjectId' => (string) $event->subject_id,
            'occurredAt' => $event->occurred_at->utc()->toIso8601String(),
            'actorEmail' => $event->actor?->email,
            'authorityReference' => $event->authority_reference,
            'changeReason' => $event->change_reason,
            'beforeSnapshot' => $event->before_snapshot,
            'afterSnapshot' => $event->after_snapshot,
        ];
    }

    /**
     * @param  Collection<int, Member>  $members
     * @return list<array{id: string, fullName: string, pmaNumber: string|null, membershipClassification: string, standing: string}>
     */
    public static function memberOptions(Collection $members): array
    {
        return array_values($members->map(static fn (Member $member): array => [
            'id' => (string) $member->id,
            'fullName' => $member->fullName(),
            'pmaNumber' => $member->pma_number,
            'membershipClassification' => $member->classification->name ?? $member->membership_classification,
            'standing' => $member->standing->value,
        ])->all());
    }
}
