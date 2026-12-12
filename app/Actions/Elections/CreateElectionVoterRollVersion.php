<?php

namespace App\Actions\Elections;

use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\ElectionVoterRollEventType;
use App\Enums\ElectionVoterRollVersionStatus;
use App\Models\Election;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollVersion;
use App\Models\User;
use App\Support\Elections\ElectionVoterRollAuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateElectionVoterRollVersion
{
    public function __construct(
        private readonly ElectionVoterRollAuditRecorder $auditRecorder,
    ) {}

    public function execute(
        User $actor,
        Election $election,
        string $listSource,
        string $authorityReference,
        ?string $changeSummary = null,
    ): ElectionVoterRollVersion {
        $normalizedSource = trim($listSource);
        $normalizedAuthority = trim($authorityReference);
        $normalizedSummary = $changeSummary !== null && trim($changeSummary) !== '' ? trim($changeSummary) : null;

        try {
            return DB::transaction(function () use (
                $actor,
                $election,
                $normalizedSource,
                $normalizedAuthority,
                $normalizedSummary,
            ): ElectionVoterRollVersion {
                /** @var Election $lockedElection */
                $lockedElection = Election::query()
                    ->whereKey($election->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $existingDraft = ElectionVoterRollVersion::query()
                    ->where('election_id', $lockedElection->id)
                    ->where('status', ElectionVoterRollVersionStatus::Draft->value)
                    ->first();

                if ($existingDraft !== null) {
                    throw ValidationException::withMessages([
                        'roll' => sprintf(
                            'Draft voter roll version %d is already open for this election. Freeze it before creating a newer version.',
                            $existingDraft->version_number,
                        ),
                    ]);
                }

                $currentFrozen = ElectionVoterRollVersion::query()
                    ->where('election_id', $lockedElection->id)
                    ->where('status', ElectionVoterRollVersionStatus::Frozen->value)
                    ->where('is_current', true)
                    ->first();

                if ($currentFrozen !== null && $normalizedSummary === null) {
                    throw ValidationException::withMessages([
                        'change_summary' => 'Describe the authorized basis and effective changes for revising the current frozen roll.',
                    ]);
                }

                $maxVersion = (int) (ElectionVoterRollVersion::query()
                    ->where('election_id', $lockedElection->id)
                    ->max('version_number') ?? 0);

                $occurredAt = CarbonImmutable::now('UTC');

                $version = ElectionVoterRollVersion::query()->create([
                    'election_id' => $lockedElection->id,
                    'version_number' => $maxVersion + 1,
                    'status' => ElectionVoterRollVersionStatus::Draft,
                    'is_current' => false,
                    'parent_version_id' => $currentFrozen?->id,
                    'list_source' => $normalizedSource,
                    'authority_reference' => $normalizedAuthority,
                    'change_summary' => $normalizedSummary,
                    'effective_changes_snapshot' => null,
                    'frozen_at' => null,
                    'frozen_by_user_id' => null,
                    'created_by_user_id' => $actor->id,
                    'updated_by_user_id' => $actor->id,
                ]);

                $carriedAdmittedCount = 0;
                $carriedHeldCount = 0;

                if ($currentFrozen !== null) {
                    $parentEntries = ElectionVoterRollEntry::query()
                        ->where('election_id', $lockedElection->id)
                        ->where('election_voter_roll_version_id', $currentFrozen->id)
                        ->whereIn('entry_status', [
                            ElectionVoterRollEntryStatus::Admitted->value,
                            ElectionVoterRollEntryStatus::HeldUnresolved->value,
                        ])
                        ->orderBy('id')
                        ->get();

                    foreach ($parentEntries as $parentEntry) {
                        ElectionVoterRollEntry::query()->create([
                            'election_id' => $lockedElection->id,
                            'election_voter_roll_version_id' => $version->id,
                            'member_id' => $parentEntry->member_id,
                            'legacy_identity_candidate_id' => $parentEntry->legacy_identity_candidate_id,
                            'entry_status' => $parentEntry->entry_status,
                            'admission_basis' => $parentEntry->admission_basis,
                            'grants_roll_eligibility' => $parentEntry->grants_roll_eligibility,
                            'source_reference' => $parentEntry->source_reference,
                            'authority_reference' => $parentEntry->authority_reference,
                            'unresolved_identity_label' => $parentEntry->unresolved_identity_label,
                            'unresolved_identifier_reference' => $parentEntry->unresolved_identifier_reference,
                            'contact_channel_status' => $parentEntry->contact_channel_status,
                            'exception_evidence' => $parentEntry->exception_evidence,
                            'exception_authority_reference' => $parentEntry->exception_authority_reference,
                            'change_reason' => $parentEntry->change_reason,
                            'previous_entry_id' => $parentEntry->id,
                            'recorded_by_user_id' => $actor->id,
                            'updated_by_user_id' => $actor->id,
                        ]);

                        if ($parentEntry->entry_status === ElectionVoterRollEntryStatus::Admitted) {
                            $carriedAdmittedCount++;
                        } else {
                            $carriedHeldCount++;
                        }
                    }
                }

                $snapshot = $this->auditRecorder->versionSnapshot($version);
                $snapshot['carried_admitted_count'] = $carriedAdmittedCount;
                $snapshot['carried_held_count'] = $carriedHeldCount;

                $this->auditRecorder->record(
                    election: $lockedElection,
                    version: $version,
                    actor: $actor,
                    eventType: ElectionVoterRollEventType::RollVersionCreated,
                    subjectType: 'roll_version',
                    subjectId: $version->id,
                    authorityReference: $normalizedAuthority,
                    changeReason: $normalizedSummary,
                    beforeSnapshot: $currentFrozen !== null ? $this->auditRecorder->versionSnapshot($currentFrozen) : null,
                    afterSnapshot: $snapshot,
                    occurredAt: $occurredAt,
                );

                return $version;
            });
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === '23505') {
                throw ValidationException::withMessages([
                    'roll' => 'Another draft voter roll version was already created for this election.',
                ]);
            }

            throw $exception;
        }
    }
}
