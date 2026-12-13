<?php

namespace App\Actions\Elections;

use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\ElectionVoterRollEventType;
use App\Enums\ElectionVoterRollVersionStatus;
use App\Models\Election;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollVersion;
use App\Models\User;
use App\Support\Elections\ElectionVoterRollAuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FreezeElectionVoterRollVersion
{
    public function __construct(
        private readonly ElectionVoterRollAuditRecorder $auditRecorder,
    ) {}

    public function execute(
        User $actor,
        Election $election,
        ElectionVoterRollVersion $version,
    ): ElectionVoterRollVersion {
        return DB::transaction(function () use ($actor, $election, $version): ElectionVoterRollVersion {
            /** @var Election $lockedElection */
            $lockedElection = Election::query()
                ->whereKey($election->id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var ElectionVoterRollVersion $lockedVersion */
            $lockedVersion = ElectionVoterRollVersion::query()
                ->where('election_id', $lockedElection->id)
                ->whereKey($version->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedVersion->isDraft()) {
                throw ValidationException::withMessages([
                    'roll' => sprintf(
                        'Voter roll version %d is already frozen and immutable.',
                        $lockedVersion->version_number,
                    ),
                ]);
            }

            $entries = ElectionVoterRollEntry::query()
                ->where('election_id', $lockedElection->id)
                ->where('election_voter_roll_version_id', $lockedVersion->id)
                ->get();

            $admittedEntries = $entries->filter(
                static fn (ElectionVoterRollEntry $entry): bool => $entry->entry_status === ElectionVoterRollEntryStatus::Admitted,
            );

            if ($admittedEntries->isEmpty()) {
                throw ValidationException::withMessages([
                    'roll' => 'Add at least one admitted voter before freezing this voter roll version.',
                ]);
            }

            $parentVersion = $lockedVersion->parent_version_id !== null
                ? ElectionVoterRollVersion::query()
                    ->where('election_id', $lockedElection->id)
                    ->whereKey($lockedVersion->parent_version_id)
                    ->first()
                : null;

            $carriedForwardCount = $admittedEntries
                ->filter(static fn (ElectionVoterRollEntry $entry): bool => $entry->previous_entry_id !== null)
                ->count();

            $newlyAdmittedCount = $admittedEntries
                ->filter(static fn (ElectionVoterRollEntry $entry): bool => $entry->previous_entry_id === null)
                ->count();

            $exemptCount = $admittedEntries
                ->filter(static fn (ElectionVoterRollEntry $entry): bool => $entry->admission_basis === ElectionVoterRollAdmissionBasis::ApprovedExempt)
                ->count();

            $removedCount = $entries
                ->filter(static fn (ElectionVoterRollEntry $entry): bool => $entry->entry_status === ElectionVoterRollEntryStatus::Removed)
                ->count();

            $heldUnresolvedCount = $entries
                ->filter(static fn (ElectionVoterRollEntry $entry): bool => $entry->entry_status === ElectionVoterRollEntryStatus::HeldUnresolved)
                ->count();

            $snapshot = [
                'parent_version_number' => $parentVersion?->version_number,
                'admitted_count' => $admittedEntries->count(),
                'carried_forward_count' => $carriedForwardCount,
                'newly_admitted_count' => $newlyAdmittedCount,
                'exempt_count' => $exemptCount,
                'removed_count' => $removedCount,
                'held_unresolved_count' => $heldUnresolvedCount,
            ];

            $beforeSnapshot = $this->auditRecorder->versionSnapshot($lockedVersion);
            $occurredAt = CarbonImmutable::now('UTC');

            ElectionVoterRollVersion::query()
                ->where('election_id', $lockedElection->id)
                ->where('is_current', true)
                ->update([
                    'is_current' => false,
                    'updated_by_user_id' => $actor->id,
                    'updated_at' => $occurredAt,
                ]);

            $lockedVersion->fill([
                'status' => ElectionVoterRollVersionStatus::Frozen,
                'is_current' => true,
                'effective_changes_snapshot' => $snapshot,
                'frozen_at' => $occurredAt,
                'frozen_by_user_id' => $actor->id,
                'updated_by_user_id' => $actor->id,
            ]);
            $lockedVersion->save();

            $this->auditRecorder->record(
                election: $lockedElection,
                version: $lockedVersion,
                actor: $actor,
                eventType: ElectionVoterRollEventType::RollVersionFrozen,
                subjectType: 'roll_version',
                subjectId: $lockedVersion->id,
                authorityReference: $lockedVersion->authority_reference,
                changeReason: $lockedVersion->change_summary,
                beforeSnapshot: $beforeSnapshot,
                afterSnapshot: $this->auditRecorder->versionSnapshot($lockedVersion),
                occurredAt: $occurredAt,
            );

            return $lockedVersion;
        });
    }
}
