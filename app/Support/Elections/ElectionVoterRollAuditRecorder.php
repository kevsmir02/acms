<?php

namespace App\Support\Elections;

use App\Enums\ElectionVoterRollEventType;
use App\Models\Election;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollEvent;
use App\Models\ElectionVoterRollVersion;
use App\Models\User;
use Carbon\CarbonImmutable;

class ElectionVoterRollAuditRecorder
{
    /**
     * @param  array<string, mixed>|null  $beforeSnapshot
     * @param  array<string, mixed>  $afterSnapshot
     */
    public function record(
        Election $election,
        ElectionVoterRollVersion $version,
        User $actor,
        ElectionVoterRollEventType $eventType,
        string $subjectType,
        int $subjectId,
        string $authorityReference,
        ?string $changeReason,
        ?array $beforeSnapshot,
        array $afterSnapshot,
        ?CarbonImmutable $occurredAt = null,
    ): ElectionVoterRollEvent {
        return ElectionVoterRollEvent::query()->create([
            'election_id' => $election->id,
            'election_voter_roll_version_id' => $version->id,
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
    public function versionSnapshot(ElectionVoterRollVersion $version): array
    {
        return [
            'version_id' => $version->id,
            'version_number' => $version->version_number,
            'status' => $version->status->value,
            'is_current' => $version->is_current,
            'parent_version_id' => $version->parent_version_id,
            'list_source' => $version->list_source,
            'authority_reference' => $version->authority_reference,
            'change_summary' => $version->change_summary,
            'effective_changes_snapshot' => $version->effective_changes_snapshot,
            'frozen_at' => $version->frozen_at?->utc()->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function entrySnapshot(ElectionVoterRollEntry $entry): array
    {
        return [
            'entry_id' => $entry->id,
            'version_id' => $entry->election_voter_roll_version_id,
            'member_id' => $entry->member_id,
            'legacy_identity_candidate_id' => $entry->legacy_identity_candidate_id,
            'entry_status' => $entry->entry_status->value,
            'admission_basis' => $entry->admission_basis->value,
            'grants_roll_eligibility' => $entry->grants_roll_eligibility,
            'source_reference' => $entry->source_reference,
            'authority_reference' => $entry->authority_reference,
            'unresolved_identity_label' => $entry->unresolved_identity_label,
            'unresolved_identifier_reference' => $entry->unresolved_identifier_reference,
            'contact_channel_status' => $entry->contact_channel_status->value,
            'exception_evidence' => $entry->exception_evidence,
            'exception_authority_reference' => $entry->exception_authority_reference,
            'change_reason' => $entry->change_reason,
            'previous_entry_id' => $entry->previous_entry_id,
        ];
    }
}
