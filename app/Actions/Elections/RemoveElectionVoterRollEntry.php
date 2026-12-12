<?php

namespace App\Actions\Elections;

use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\ElectionVoterRollEventType;
use App\Models\Election;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollVersion;
use App\Models\User;
use App\Support\Elections\ElectionVoterRollAuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RemoveElectionVoterRollEntry
{
    public function __construct(
        private readonly ElectionVoterRollAuditRecorder $auditRecorder,
    ) {}

    public function execute(
        User $actor,
        Election $election,
        ElectionVoterRollVersion $version,
        ElectionVoterRollEntry $entry,
        string $authorityReference,
        string $changeReason,
    ): ElectionVoterRollEntry {
        $normalizedAuthority = trim($authorityReference);
        $normalizedReason = trim($changeReason);

        return DB::transaction(function () use (
            $actor,
            $election,
            $version,
            $entry,
            $normalizedAuthority,
            $normalizedReason,
        ): ElectionVoterRollEntry {
            /** @var ElectionVoterRollVersion $lockedVersion */
            $lockedVersion = ElectionVoterRollVersion::query()
                ->where('election_id', $election->id)
                ->whereKey($version->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedVersion->isDraft()) {
                throw ValidationException::withMessages([
                    'roll' => 'This voter roll version is frozen and immutable. Create a new draft roll version to record removals.',
                ]);
            }

            /** @var ElectionVoterRollEntry $lockedEntry */
            $lockedEntry = ElectionVoterRollEntry::query()
                ->where('election_id', $election->id)
                ->where('election_voter_roll_version_id', $lockedVersion->id)
                ->whereKey($entry->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedEntry->entry_status !== ElectionVoterRollEntryStatus::Admitted) {
                throw ValidationException::withMessages([
                    'entry' => 'Only currently admitted entries can be marked as removed from the roll.',
                ]);
            }

            $beforeSnapshot = $this->auditRecorder->entrySnapshot($lockedEntry);
            $occurredAt = CarbonImmutable::now('UTC');

            $lockedEntry->fill([
                'entry_status' => ElectionVoterRollEntryStatus::Removed,
                'admission_basis' => ElectionVoterRollAdmissionBasis::RemovedFromRoll,
                'grants_roll_eligibility' => false,
                'authority_reference' => $normalizedAuthority,
                'exception_evidence' => null,
                'exception_authority_reference' => null,
                'change_reason' => $normalizedReason,
                'updated_by_user_id' => $actor->id,
            ]);
            $lockedEntry->save();

            $lockedVersion->updated_by_user_id = $actor->id;
            $lockedVersion->save();

            $this->auditRecorder->record(
                election: $election,
                version: $lockedVersion,
                actor: $actor,
                eventType: ElectionVoterRollEventType::EntryRemoved,
                subjectType: 'roll_entry',
                subjectId: $lockedEntry->id,
                authorityReference: $normalizedAuthority,
                changeReason: $normalizedReason,
                beforeSnapshot: $beforeSnapshot,
                afterSnapshot: $this->auditRecorder->entrySnapshot($lockedEntry),
                occurredAt: $occurredAt,
            );

            return $lockedEntry;
        });
    }
}
