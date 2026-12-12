<?php

namespace App\Actions\Elections;

use App\Enums\ElectionCandidateStatus;
use App\Enums\ElectionSetupEventType;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\Member;
use App\Models\User;
use App\Support\Elections\ElectionAuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReplaceElectionCandidate
{
    public function __construct(
        private readonly ElectionAuditRecorder $auditRecorder,
    ) {}

    public function execute(
        User $actor,
        Election $election,
        ElectionCandidate $candidate,
        ?int $memberId,
        ?string $displayName,
        ?string $candidateCode,
        string $approvalSource,
        string $authorityReference,
        string $changeReason,
    ): ElectionCandidate {
        $normalizedSource = trim($approvalSource);
        $normalizedRef = trim($authorityReference);
        $normalizedReason = trim($changeReason);
        $normalizedCode = $candidateCode !== null && trim($candidateCode) !== '' ? trim($candidateCode) : null;

        if ($normalizedRef === '') {
            throw ValidationException::withMessages([
                'authority_reference' => 'Provide the authority reference authorizing this candidate replacement.',
            ]);
        }

        if (mb_strlen($normalizedReason) < 10) {
            throw ValidationException::withMessages([
                'change_reason' => 'Provide at least 10 characters explaining the authorized basis for this replacement.',
            ]);
        }

        return DB::transaction(function () use (
            $actor,
            $election,
            $candidate,
            $memberId,
            $displayName,
            $normalizedCode,
            $normalizedSource,
            $normalizedRef,
            $normalizedReason,
        ): ElectionCandidate {
            /** @var Election $lockedElection */
            $lockedElection = Election::query()
                ->whereKey($election->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedElection->isDraft()) {
                throw ValidationException::withMessages([
                    'election' => 'Return this election to draft with an authority reference before replacing candidates.',
                ]);
            }

            /** @var ElectionCandidate|null $lockedCandidate */
            $lockedCandidate = ElectionCandidate::query()
                ->where('election_id', $lockedElection->id)
                ->whereKey($candidate->id)
                ->lockForUpdate()
                ->first();

            if ($lockedCandidate === null) {
                throw ValidationException::withMessages([
                    'candidate' => 'Selected candidate does not belong to this election.',
                ]);
            }

            if (! $lockedCandidate->isActive()) {
                throw ValidationException::withMessages([
                    'candidate' => 'Only active candidates on the approved slate can be replaced.',
                ]);
            }

            /** @var ElectionPosition|null $position */
            $position = ElectionPosition::query()
                ->where('election_id', $lockedElection->id)
                ->whereKey($lockedCandidate->election_position_id)
                ->lockForUpdate()
                ->first();

            if ($position === null || ! $position->is_active) {
                throw ValidationException::withMessages([
                    'candidate' => 'Cannot replace a candidate on an inactive position.',
                ]);
            }

            $resolvedMember = null;

            if ($memberId !== null) {
                $resolvedMember = Member::query()->find($memberId);

                if ($resolvedMember === null) {
                    throw ValidationException::withMessages([
                        'member_id' => 'Selected replacement member record could not be found.',
                    ]);
                }

                if ($lockedCandidate->member_id !== null && $lockedCandidate->member_id === $resolvedMember->id) {
                    throw ValidationException::withMessages([
                        'member_id' => 'Replacement candidate cannot be the exact same member being replaced.',
                    ]);
                }

                $duplicateMember = ElectionCandidate::query()
                    ->where('election_id', $lockedElection->id)
                    ->where('election_position_id', $position->id)
                    ->where('member_id', $resolvedMember->id)
                    ->where('status', ElectionCandidateStatus::Active->value)
                    ->exists();

                if ($duplicateMember) {
                    throw ValidationException::withMessages([
                        'member_id' => 'This member is already an active candidate for this position.',
                    ]);
                }
            }

            $resolvedName = $displayName !== null && trim($displayName) !== ''
                ? trim($displayName)
                : ($resolvedMember !== null ? trim($resolvedMember->fullName()) : '');

            if ($resolvedName === '') {
                throw ValidationException::withMessages([
                    'display_name' => 'Enter the replacement candidate display name or link a member record.',
                ]);
            }

            if (mb_strtolower($resolvedName) === mb_strtolower(trim($lockedCandidate->display_name)) && $resolvedMember === null) {
                throw ValidationException::withMessages([
                    'display_name' => 'Replacement candidate display name must differ from the candidate being replaced.',
                ]);
            }

            $duplicateName = ElectionCandidate::query()
                ->where('election_id', $lockedElection->id)
                ->where('election_position_id', $position->id)
                ->where('id', '!=', $lockedCandidate->id)
                ->where('status', ElectionCandidateStatus::Active->value)
                ->whereRaw('LOWER(BTRIM(display_name)) = ?', [mb_strtolower($resolvedName)])
                ->exists();

            if ($duplicateName) {
                throw ValidationException::withMessages([
                    'display_name' => 'Another active candidate with this display name already exists for this position.',
                ]);
            }

            $beforeSnapshot = $this->auditRecorder->candidateSnapshot($lockedCandidate);
            $occurredAt = CarbonImmutable::now('UTC');

            $replacement = ElectionCandidate::query()->create([
                'election_id' => $lockedElection->id,
                'election_position_id' => $position->id,
                'member_id' => $resolvedMember?->id,
                'display_name' => $resolvedName,
                'candidate_code' => $normalizedCode,
                'status' => ElectionCandidateStatus::Active,
                'replaced_by_candidate_id' => null,
                'sort_order' => $lockedCandidate->sort_order,
                'approval_source' => $normalizedSource,
                'approval_reference' => $normalizedRef,
                'status_changed_at' => null,
                'status_change_reason' => null,
                'status_change_authority_reference' => null,
                'created_by_user_id' => $actor->id,
                'updated_by_user_id' => $actor->id,
            ]);

            $lockedCandidate->fill([
                'status' => ElectionCandidateStatus::Replaced,
                'replaced_by_candidate_id' => $replacement->id,
                'status_changed_at' => $occurredAt,
                'status_change_reason' => $normalizedReason,
                'status_change_authority_reference' => $normalizedRef,
                'updated_by_user_id' => $actor->id,
            ]);
            $lockedCandidate->save();

            $this->auditRecorder->record(
                election: $lockedElection,
                actor: $actor,
                eventType: ElectionSetupEventType::CandidateReplaced,
                subjectType: 'candidate',
                subjectId: $lockedCandidate->id,
                authorityReference: $normalizedRef,
                changeReason: $normalizedReason,
                beforeSnapshot: $beforeSnapshot,
                afterSnapshot: [
                    'replaced_candidate' => $this->auditRecorder->candidateSnapshot($lockedCandidate),
                    'replacement_candidate' => $this->auditRecorder->candidateSnapshot($replacement),
                ],
                occurredAt: $occurredAt,
            );

            return $replacement;
        });
    }
}
