<?php

namespace App\Actions\Elections;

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

class DiscardDraftVoterRollEntry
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
    ): void {
        $normalizedAuthority = trim($authorityReference);
        $normalizedReason = trim($changeReason);

        DB::transaction(function () use (
            $actor,
            $election,
            $version,
            $entry,
            $normalizedAuthority,
            $normalizedReason,
        ): void {
            /** @var ElectionVoterRollVersion $lockedVersion */
            $lockedVersion = ElectionVoterRollVersion::query()
                ->where('election_id', $election->id)
                ->whereKey($version->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedVersion->isDraft()) {
                throw ValidationException::withMessages([
                    'roll' => 'Entries in a frozen voter roll version are immutable and cannot be discarded.',
                ]);
            }

            /** @var ElectionVoterRollEntry $lockedEntry */
            $lockedEntry = ElectionVoterRollEntry::query()
                ->where('election_id', $election->id)
                ->where('election_voter_roll_version_id', $lockedVersion->id)
                ->whereKey($entry->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedEntry->previous_entry_id !== null && $lockedEntry->entry_status === ElectionVoterRollEntryStatus::Admitted) {
                throw ValidationException::withMessages([
                    'entry' => 'Carried-forward admitted voters must be recorded as removed rather than discarded so effective changes remain auditable.',
                ]);
            }

            $beforeSnapshot = $this->auditRecorder->entrySnapshot($lockedEntry);
            $entryId = $lockedEntry->id;
            $occurredAt = CarbonImmutable::now('UTC');

            $lockedEntry->delete();

            $lockedVersion->updated_by_user_id = $actor->id;
            $lockedVersion->save();

            $this->auditRecorder->record(
                election: $election,
                version: $lockedVersion,
                actor: $actor,
                eventType: ElectionVoterRollEventType::DraftEntryDeleted,
                subjectType: 'roll_entry',
                subjectId: $entryId,
                authorityReference: $normalizedAuthority,
                changeReason: $normalizedReason,
                beforeSnapshot: $beforeSnapshot,
                afterSnapshot: [
                    'entry_id' => $entryId,
                    'discarded' => true,
                ],
                occurredAt: $occurredAt,
            );
        });
    }
}
