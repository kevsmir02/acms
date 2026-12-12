<?php

namespace App\Support\Elections;

use App\Enums\ElectionSetupEventType;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\ElectionSetupEvent;
use App\Models\User;
use Carbon\CarbonImmutable;

class ElectionAuditRecorder
{
    /**
     * @param  array<string, mixed>|null  $beforeSnapshot
     * @param  array<string, mixed>  $afterSnapshot
     */
    public function record(
        Election $election,
        User $actor,
        ElectionSetupEventType $eventType,
        string $subjectType,
        int $subjectId,
        string $authorityReference,
        ?string $changeReason,
        ?array $beforeSnapshot,
        array $afterSnapshot,
        ?CarbonImmutable $occurredAt = null,
    ): ElectionSetupEvent {
        return ElectionSetupEvent::query()->create([
            'election_id' => $election->id,
            'actor_user_id' => $actor->id,
            'event_type' => $eventType,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'occurred_at' => ($occurredAt ?? CarbonImmutable::now('UTC'))->utc(),
            'authority_reference' => trim($authorityReference),
            'change_reason' => $changeReason !== null && trim($changeReason) !== '' ? trim($changeReason) : null,
            'before_snapshot' => $beforeSnapshot,
            'after_snapshot' => $afterSnapshot,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function electionSnapshot(Election $election): array
    {
        return [
            'election_code' => $election->election_code,
            'title' => $election->title,
            'scope_label' => $election->scope_label,
            'authority_source' => $election->authority_source,
            'authority_reference' => $election->authority_reference,
            'setup_notes' => $election->setup_notes,
            'voting_opens_at' => $election->voting_opens_at->utc()->toIso8601String(),
            'voting_closes_at' => $election->voting_closes_at->utc()->toIso8601String(),
            'preparation_status' => $election->preparation_status->value,
            'voting_status' => $election->voting_status->value,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function positionSnapshot(ElectionPosition $position): array
    {
        return [
            'position_id' => $position->id,
            'title' => $position->title,
            'seat_count' => $position->seat_count,
            'sort_order' => $position->sort_order,
            'authority_reference' => $position->authority_reference,
            'is_active' => $position->is_active,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function candidateSnapshot(ElectionCandidate $candidate): array
    {
        return [
            'candidate_id' => $candidate->id,
            'election_position_id' => $candidate->election_position_id,
            'member_id' => $candidate->member_id,
            'display_name' => $candidate->display_name,
            'candidate_code' => $candidate->candidate_code,
            'status' => $candidate->status->value,
            'replaced_by_candidate_id' => $candidate->replaced_by_candidate_id,
            'sort_order' => $candidate->sort_order,
            'approval_source' => $candidate->approval_source,
            'approval_reference' => $candidate->approval_reference,
        ];
    }
}
