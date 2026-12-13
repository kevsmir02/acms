<?php

namespace App\Http\Presenters;

use App\Enums\ElectionVoterContactChannelStatus;
use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollEvent;
use App\Models\ElectionVoterRollVersion;
use App\Models\LegacyIdentityCandidate;
use Illuminate\Support\Collection;

class ElectionVoterRollPresenter
{
    /**
     * @return list<array{value: string, label: string}>
     */
    public static function admissionBasisOptions(): array
    {
        return array_map(
            static fn (ElectionVoterRollAdmissionBasis $basis): array => [
                'value' => $basis->value,
                'label' => $basis->label(),
            ],
            ElectionVoterRollAdmissionBasis::admissionCases(),
        );
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function holdBasisOptions(): array
    {
        return array_map(
            static fn (ElectionVoterRollAdmissionBasis $basis): array => [
                'value' => $basis->value,
                'label' => $basis->label(),
            ],
            ElectionVoterRollAdmissionBasis::holdCases(),
        );
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function contactChannelStatusOptions(): array
    {
        return array_map(
            static fn (ElectionVoterContactChannelStatus $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
            ],
            ElectionVoterContactChannelStatus::cases(),
        );
    }

    /**
     * @param  Collection<int, ElectionVoterRollVersion>  $versions
     * @return array{
     *     totalVersionsCount: int,
     *     currentVersionNumber: int|null,
     *     currentAdmittedCount: int,
     *     currentHeldCount: int,
     *     currentRemovedCount: int,
     *     currentFrozenAt: string|null,
     *     hasDraftVersion: bool,
     *     draftVersionNumber: int|null
     * }
     */
    public static function electionRollSummary(Collection $versions): array
    {
        $current = $versions->first(
            static fn (ElectionVoterRollVersion $version): bool => $version->is_current && $version->isFrozen(),
        );
        $draft = $versions->first(
            static fn (ElectionVoterRollVersion $version): bool => $version->isDraft(),
        );

        $snapshot = $current?->effective_changes_snapshot;

        return [
            'totalVersionsCount' => $versions->count(),
            'currentVersionNumber' => $current?->version_number,
            'currentAdmittedCount' => is_array($snapshot) ? (int) ($snapshot['admitted_count'] ?? 0) : 0,
            'currentHeldCount' => is_array($snapshot) ? (int) ($snapshot['held_unresolved_count'] ?? 0) : 0,
            'currentRemovedCount' => is_array($snapshot) ? (int) ($snapshot['removed_count'] ?? 0) : 0,
            'currentFrozenAt' => $current?->frozen_at?->utc()->toIso8601String(),
            'hasDraftVersion' => $draft !== null,
            'draftVersionNumber' => $draft?->version_number,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function versionSummary(ElectionVoterRollVersion $version): array
    {
        $snapshot = $version->effective_changes_snapshot;

        return [
            'id' => (string) $version->id,
            'versionNumber' => $version->version_number,
            'status' => $version->status->value,
            'statusLabel' => $version->status->label(),
            'isCurrent' => $version->is_current,
            'parentVersionId' => $version->parent_version_id !== null ? (string) $version->parent_version_id : null,
            'parentVersionNumber' => $version->parentVersion?->version_number,
            'listSource' => $version->list_source,
            'authorityReference' => $version->authority_reference,
            'changeSummary' => $version->change_summary,
            'effectiveChanges' => is_array($snapshot) ? [
                'parentVersionNumber' => isset($snapshot['parent_version_number']) ? (int) $snapshot['parent_version_number'] : null,
                'admittedCount' => (int) ($snapshot['admitted_count'] ?? 0),
                'carriedForwardCount' => (int) ($snapshot['carried_forward_count'] ?? 0),
                'newlyAdmittedCount' => (int) ($snapshot['newly_admitted_count'] ?? 0),
                'exemptCount' => (int) ($snapshot['exempt_count'] ?? 0),
                'removedCount' => (int) ($snapshot['removed_count'] ?? 0),
                'heldUnresolvedCount' => (int) ($snapshot['held_unresolved_count'] ?? 0),
            ] : null,
            'admittedCount' => (int) ($version->getAttribute('admitted_entries_count') ?? 0),
            'heldUnresolvedCount' => (int) ($version->getAttribute('held_entries_count') ?? 0),
            'removedCount' => (int) ($version->getAttribute('removed_entries_count') ?? 0),
            'frozenAt' => $version->frozen_at?->utc()->toIso8601String(),
            'frozenByEmail' => $version->frozenBy?->email,
            'createdAt' => $version->created_at->utc()->toIso8601String(),
            'createdByEmail' => $version->createdBy?->email,
            'updatedAt' => $version->updated_at->utc()->toIso8601String(),
            'updatedByEmail' => $version->updatedBy?->email,
        ];
    }

    /**
     * @param  Collection<int, ElectionVoterRollEntry>  $entries
     * @return array<string, mixed>
     */
    public static function versionDetail(ElectionVoterRollVersion $version, Collection $entries): array
    {
        $admitted = $entries->filter(
            static fn (ElectionVoterRollEntry $entry): bool => $entry->entry_status === ElectionVoterRollEntryStatus::Admitted,
        );
        $held = $entries->filter(
            static fn (ElectionVoterRollEntry $entry): bool => $entry->entry_status === ElectionVoterRollEntryStatus::HeldUnresolved,
        );
        $removed = $entries->filter(
            static fn (ElectionVoterRollEntry $entry): bool => $entry->entry_status === ElectionVoterRollEntryStatus::Removed,
        );

        $liveMetrics = [
            'parentVersionNumber' => $version->parentVersion?->version_number,
            'admittedCount' => $admitted->count(),
            'carriedForwardCount' => $admitted->filter(static fn (ElectionVoterRollEntry $entry): bool => $entry->previous_entry_id !== null)->count(),
            'newlyAdmittedCount' => $admitted->filter(static fn (ElectionVoterRollEntry $entry): bool => $entry->previous_entry_id === null)->count(),
            'exemptCount' => $admitted->filter(static fn (ElectionVoterRollEntry $entry): bool => $entry->admission_basis === ElectionVoterRollAdmissionBasis::ApprovedExempt)->count(),
            'removedCount' => $removed->count(),
            'heldUnresolvedCount' => $held->count(),
        ];

        $summary = self::versionSummary($version);
        $summary['admittedCount'] = $admitted->count();
        $summary['heldUnresolvedCount'] = $held->count();
        $summary['removedCount'] = $removed->count();
        $summary['liveMetrics'] = $liveMetrics;

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    public static function entry(ElectionVoterRollEntry $entry): array
    {
        $legacyCandidate = $entry->legacyIdentityCandidate;

        return [
            'id' => (string) $entry->id,
            'versionId' => (string) $entry->election_voter_roll_version_id,
            'memberId' => $entry->member_id !== null ? (string) $entry->member_id : null,
            'memberFullName' => $entry->member?->fullName(),
            'memberPmaNumber' => $entry->member?->pma_number,
            'memberClassification' => $entry->member?->membershipClassificationLabel(),
            'memberStanding' => $entry->member?->standing->value,
            'legacyIdentityCandidateId' => $entry->legacy_identity_candidate_id !== null
                ? (string) $entry->legacy_identity_candidate_id
                : null,
            'legacyIdentityCandidateLabel' => $legacyCandidate !== null
                ? trim(implode(' ', array_filter([
                    $legacyCandidate->first_name,
                    $legacyCandidate->middle_name,
                    $legacyCandidate->last_name,
                ]))).' ('.$legacyCandidate->legacy_source_record_ref.')'
                : null,
            'entryStatus' => $entry->entry_status->value,
            'entryStatusLabel' => $entry->entry_status->label(),
            'admissionBasis' => $entry->admission_basis->value,
            'admissionBasisLabel' => $entry->admission_basis->label(),
            'grantsRollEligibility' => $entry->grants_roll_eligibility,
            'carriedForward' => $entry->previous_entry_id !== null,
            'sourceReference' => $entry->source_reference,
            'authorityReference' => $entry->authority_reference,
            'unresolvedIdentityLabel' => $entry->unresolved_identity_label,
            'unresolvedIdentifierReference' => $entry->unresolved_identifier_reference,
            'contactChannelStatus' => $entry->contact_channel_status->value,
            'contactChannelStatusLabel' => $entry->contact_channel_status->label(),
            'exceptionEvidence' => $entry->exception_evidence,
            'exceptionAuthorityReference' => $entry->exception_authority_reference,
            'changeReason' => $entry->change_reason,
            'recordedAt' => $entry->created_at->utc()->toIso8601String(),
            'recordedByEmail' => $entry->recordedBy?->email,
            'updatedAt' => $entry->updated_at->utc()->toIso8601String(),
            'updatedByEmail' => $entry->updatedBy?->email,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function event(ElectionVoterRollEvent $event): array
    {
        return [
            'id' => (string) $event->id,
            'versionId' => (string) $event->election_voter_roll_version_id,
            'versionNumber' => $event->rollVersion?->version_number,
            'eventType' => $event->event_type->value,
            'eventTypeLabel' => $event->event_type->label(),
            'subjectType' => $event->subject_type,
            'subjectId' => (string) $event->subject_id,
            'occurredAt' => $event->occurred_at->utc()->toIso8601String(),
            'actorEmail' => $event->actor?->email,
            'authorityReference' => $event->authority_reference,
            'changeReason' => $event->change_reason,
        ];
    }

    /**
     * @param  Collection<int, LegacyIdentityCandidate>  $candidates
     * @return list<array{id: string, label: string, recordRef: string, pmaNumber: string|null}>
     */
    public static function legacyCandidateOptions(Collection $candidates): array
    {
        return array_values($candidates->map(static fn (LegacyIdentityCandidate $candidate): array => [
            'id' => (string) $candidate->id,
            'label' => trim(implode(' ', array_filter([
                $candidate->first_name,
                $candidate->middle_name,
                $candidate->last_name,
            ]))),
            'recordRef' => $candidate->legacy_source_record_ref,
            'pmaNumber' => $candidate->pma_number,
        ])->all());
    }
}
