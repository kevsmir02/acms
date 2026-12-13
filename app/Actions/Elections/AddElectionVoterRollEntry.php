<?php

namespace App\Actions\Elections;

use App\Enums\ElectionVoterContactChannelStatus;
use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\ElectionVoterRollEventType;
use App\Models\Election;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollVersion;
use App\Models\LegacyIdentityCandidate;
use App\Models\Member;
use App\Models\User;
use App\Support\Elections\ElectionVoterRollAuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AddElectionVoterRollEntry
{
    public function __construct(
        private readonly ElectionVoterRollAuditRecorder $auditRecorder,
    ) {}

    public function execute(
        User $actor,
        Election $election,
        ElectionVoterRollVersion $version,
        ElectionVoterRollEntryStatus $entryStatus,
        ElectionVoterRollAdmissionBasis $admissionBasis,
        ?int $memberId,
        ?int $legacyIdentityCandidateId,
        string $sourceReference,
        string $authorityReference,
        ElectionVoterContactChannelStatus $contactChannelStatus = ElectionVoterContactChannelStatus::NotAssessed,
        ?string $unresolvedIdentityLabel = null,
        ?string $unresolvedIdentifierReference = null,
        ?string $exceptionEvidence = null,
        ?string $exceptionAuthorityReference = null,
        ?string $changeReason = null,
    ): ElectionVoterRollEntry {
        $normalizedSourceRef = trim($sourceReference);
        $normalizedAuthorityRef = trim($authorityReference);
        $normalizedUnresolvedLabel = $unresolvedIdentityLabel !== null && trim($unresolvedIdentityLabel) !== ''
            ? trim($unresolvedIdentityLabel)
            : null;
        $normalizedUnresolvedIdentifier = $unresolvedIdentifierReference !== null && trim($unresolvedIdentifierReference) !== ''
            ? trim($unresolvedIdentifierReference)
            : null;
        $normalizedExceptionEvidence = $exceptionEvidence !== null && trim($exceptionEvidence) !== ''
            ? trim($exceptionEvidence)
            : null;
        $normalizedExceptionAuthority = $exceptionAuthorityReference !== null && trim($exceptionAuthorityReference) !== ''
            ? trim($exceptionAuthorityReference)
            : null;
        $normalizedChangeReason = $changeReason !== null && trim($changeReason) !== ''
            ? trim($changeReason)
            : null;

        if ($entryStatus === ElectionVoterRollEntryStatus::Removed) {
            throw ValidationException::withMessages([
                'entry_status' => 'Use the explicit removal action to record a removed voter.',
            ]);
        }

        if ($admissionBasis->entryStatus() !== $entryStatus) {
            throw ValidationException::withMessages([
                'admission_basis' => 'The selected basis does not match the chosen entry status.',
            ]);
        }

        if ($entryStatus === ElectionVoterRollEntryStatus::Admitted) {
            if ($memberId === null) {
                throw ValidationException::withMessages([
                    'member_id' => 'Select a verified Member record before admitting a voter to the roll.',
                ]);
            }

            if ($admissionBasis === ElectionVoterRollAdmissionBasis::ApprovedExempt) {
                $errors = [];

                if ($normalizedExceptionEvidence === null) {
                    $errors['exception_evidence'] = 'Provide explicit exception evidence for an approved exempt voter.';
                }

                if ($normalizedExceptionAuthority === null) {
                    $errors['exception_authority_reference'] = 'Provide the authorizing exception reference for an approved exempt voter.';
                }

                if ($errors !== []) {
                    throw ValidationException::withMessages($errors);
                }
            }

            if ($admissionBasis === ElectionVoterRollAdmissionBasis::NewlyAdmitted && $normalizedChangeReason === null) {
                throw ValidationException::withMessages([
                    'change_reason' => 'Provide the authorized basis for newly admitting this voter.',
                ]);
            }
        }

        if ($entryStatus === ElectionVoterRollEntryStatus::HeldUnresolved) {
            $errors = [];

            if ($normalizedChangeReason === null) {
                $errors['change_reason'] = 'Explain why this entry is held as unresolved without granting voting access.';
            }

            if ($memberId === null && $legacyIdentityCandidateId === null && $normalizedUnresolvedLabel === null) {
                $errors['unresolved_identity_label'] = 'Link a Member, link a legacy identity candidate, or provide an unresolved identity label.';
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }

        try {
            return DB::transaction(function () use (
                $actor,
                $election,
                $version,
                $entryStatus,
                $admissionBasis,
                $memberId,
                $legacyIdentityCandidateId,
                $normalizedSourceRef,
                $normalizedAuthorityRef,
                $contactChannelStatus,
                $normalizedUnresolvedLabel,
                $normalizedUnresolvedIdentifier,
                $normalizedExceptionEvidence,
                $normalizedExceptionAuthority,
                $normalizedChangeReason,
            ): ElectionVoterRollEntry {
                /** @var ElectionVoterRollVersion $lockedVersion */
                $lockedVersion = ElectionVoterRollVersion::query()
                    ->where('election_id', $election->id)
                    ->whereKey($version->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $lockedVersion->isDraft()) {
                    throw ValidationException::withMessages([
                        'roll' => 'This voter roll version is frozen and immutable. Create a new draft roll version to record changes.',
                    ]);
                }

                if ($memberId !== null) {
                    $member = Member::query()->find($memberId);

                    if (! $member instanceof Member) {
                        throw ValidationException::withMessages([
                            'member_id' => 'The selected Member record could not be found.',
                        ]);
                    }

                    if ($entryStatus === ElectionVoterRollEntryStatus::Admitted && $member->standing->isClosed()) {
                        throw ValidationException::withMessages([
                            'member_id' => 'Cannot admit a closed (deceased) Member record to the Eligible voter roll.',
                        ]);
                    }
                }

                if ($legacyIdentityCandidateId !== null && ! LegacyIdentityCandidate::query()->whereKey($legacyIdentityCandidateId)->exists()) {
                    throw ValidationException::withMessages([
                        'legacy_identity_candidate_id' => 'The selected legacy identity candidate could not be found.',
                    ]);
                }

                if ($entryStatus === ElectionVoterRollEntryStatus::Admitted) {
                    $existingDecision = ElectionVoterRollEntry::query()
                        ->where('election_voter_roll_version_id', $lockedVersion->id)
                        ->where('member_id', $memberId)
                        ->whereIn('entry_status', [
                            ElectionVoterRollEntryStatus::Admitted->value,
                            ElectionVoterRollEntryStatus::Removed->value,
                        ])
                        ->first();

                    if ($existingDecision !== null) {
                        if ($existingDecision->entry_status === ElectionVoterRollEntryStatus::Admitted) {
                            throw ValidationException::withMessages([
                                'member_id' => 'This member is already admitted on this roll version. Each admitted voter may be bound at most once per Election roll version.',
                            ]);
                        }

                        throw ValidationException::withMessages([
                            'member_id' => 'This member is already recorded as removed in this roll version.',
                        ]);
                    }
                }

                $grantsRollEligibility = $entryStatus === ElectionVoterRollEntryStatus::Admitted;
                $occurredAt = CarbonImmutable::now('UTC');

                $entry = ElectionVoterRollEntry::query()->create([
                    'election_id' => $election->id,
                    'election_voter_roll_version_id' => $lockedVersion->id,
                    'member_id' => $memberId,
                    'legacy_identity_candidate_id' => $entryStatus === ElectionVoterRollEntryStatus::HeldUnresolved
                        ? $legacyIdentityCandidateId
                        : null,
                    'entry_status' => $entryStatus,
                    'admission_basis' => $admissionBasis,
                    'grants_roll_eligibility' => $grantsRollEligibility,
                    'source_reference' => $normalizedSourceRef,
                    'authority_reference' => $normalizedAuthorityRef,
                    'unresolved_identity_label' => $entryStatus === ElectionVoterRollEntryStatus::HeldUnresolved
                        ? $normalizedUnresolvedLabel
                        : null,
                    'unresolved_identifier_reference' => $entryStatus === ElectionVoterRollEntryStatus::HeldUnresolved
                        ? $normalizedUnresolvedIdentifier
                        : null,
                    'contact_channel_status' => $contactChannelStatus,
                    'exception_evidence' => $admissionBasis === ElectionVoterRollAdmissionBasis::ApprovedExempt
                        ? $normalizedExceptionEvidence
                        : null,
                    'exception_authority_reference' => $admissionBasis === ElectionVoterRollAdmissionBasis::ApprovedExempt
                        ? $normalizedExceptionAuthority
                        : null,
                    'change_reason' => $normalizedChangeReason,
                    'previous_entry_id' => null,
                    'recorded_by_user_id' => $actor->id,
                    'updated_by_user_id' => $actor->id,
                ]);

                $lockedVersion->updated_by_user_id = $actor->id;
                $lockedVersion->save();

                $this->auditRecorder->record(
                    election: $election,
                    version: $lockedVersion,
                    actor: $actor,
                    eventType: $entryStatus === ElectionVoterRollEntryStatus::Admitted
                        ? ElectionVoterRollEventType::EntryAdmitted
                        : ElectionVoterRollEventType::EntryHeldUnresolved,
                    subjectType: 'roll_entry',
                    subjectId: $entry->id,
                    authorityReference: $normalizedAuthorityRef,
                    changeReason: $normalizedChangeReason,
                    beforeSnapshot: null,
                    afterSnapshot: $this->auditRecorder->entrySnapshot($entry),
                    occurredAt: $occurredAt,
                );

                return $entry;
            });
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === '23505') {
                throw ValidationException::withMessages([
                    'member_id' => 'This member is already admitted on this roll version. Each admitted voter may be bound at most once per Election roll version.',
                ]);
            }

            throw $exception;
        }
    }
}
