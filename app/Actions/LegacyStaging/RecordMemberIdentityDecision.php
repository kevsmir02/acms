<?php

namespace App\Actions\LegacyStaging;

use App\Enums\MemberIdentityClassification;
use App\Enums\MemberIdentityDecisionOutcome;
use App\Enums\MemberIdentityDecisionReviewStatus;
use App\Enums\MemberIdentityResolutionStatus;
use App\Models\LegacyIdentityCandidate;
use App\Models\Member;
use App\Models\MemberIdentityDecision;
use App\Models\User;
use App\Support\LegacyStaging\MemberIdentityConflictClassifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordMemberIdentityDecision
{
    public function __construct(
        private readonly MemberIdentityConflictClassifier $classifier,
    ) {}

    public function execute(
        User $actor,
        LegacyIdentityCandidate $candidate,
        MemberIdentityClassification $classification,
        MemberIdentityDecisionOutcome $outcome,
        string $rationale,
        ?string $evidenceReference = null,
        ?int $targetMemberId = null,
        ?string $correctedPmaNumber = null,
        ?string $correctedPrcNumber = null,
    ): MemberIdentityDecision {
        $normalizedRationale = trim($rationale);
        $normalizedEvidence = $evidenceReference !== null && trim($evidenceReference) !== ''
            ? trim($evidenceReference)
            : null;
        $normalizedCorrectedPma = $correctedPmaNumber !== null && trim($correctedPmaNumber) !== ''
            ? trim($correctedPmaNumber)
            : null;
        $normalizedCorrectedPrc = $correctedPrcNumber !== null && trim($correctedPrcNumber) !== ''
            ? trim($correctedPrcNumber)
            : null;

        if ($classification === MemberIdentityClassification::Unclassified) {
            throw ValidationException::withMessages([
                'identity_classification' => 'Select an explicit identity classification (placeholder, dual_role, or competing_identifier).',
            ]);
        }

        if (! $outcome->isCompatibleWith($classification)) {
            throw ValidationException::withMessages([
                'decision_outcome' => sprintf(
                    'Decision outcome "%s" is not compatible with classification "%s".',
                    $outcome->value,
                    $classification->value,
                ),
            ]);
        }

        if ($normalizedRationale === '') {
            throw ValidationException::withMessages([
                'rationale' => 'Provide a rationale explaining this identity resolution decision.',
            ]);
        }

        if ($outcome->requiresEvidenceReference() && $normalizedEvidence === null) {
            throw ValidationException::withMessages([
                'evidence_reference' => 'An evidence or authority reference is required for this identity decision outcome.',
            ]);
        }

        if ($outcome->requiresTargetMember() && $targetMemberId === null) {
            throw ValidationException::withMessages([
                'target_member_id' => 'Select the specific operational Member record referenced by this decision.',
            ]);
        }

        if (! $outcome->requiresTargetMember() && $targetMemberId !== null) {
            throw ValidationException::withMessages([
                'target_member_id' => 'A target Member cannot be attached to a non-mapping decision outcome.',
            ]);
        }

        if ($outcome !== MemberIdentityDecisionOutcome::AuthorizeNonconflictingMapping && ($normalizedCorrectedPma !== null || $normalizedCorrectedPrc !== null)) {
            throw ValidationException::withMessages([
                'corrected_pma_number' => 'Corrected external identifiers can only be recorded with an authorized nonconflicting mapping decision.',
            ]);
        }

        if ($normalizedCorrectedPma !== null && $this->classifier->isPlaceholderIdentifier($normalizedCorrectedPma)) {
            throw ValidationException::withMessages([
                'corrected_pma_number' => 'A placeholder token cannot be recorded as an authorized corrected PMA number.',
            ]);
        }

        if ($normalizedCorrectedPrc !== null && $this->classifier->isPlaceholderIdentifier($normalizedCorrectedPrc)) {
            throw ValidationException::withMessages([
                'corrected_prc_number' => 'A placeholder token cannot be recorded as an authorized corrected PRC number.',
            ]);
        }

        return DB::transaction(function () use (
            $actor,
            $candidate,
            $classification,
            $outcome,
            $normalizedRationale,
            $normalizedEvidence,
            $targetMemberId,
            $normalizedCorrectedPma,
            $normalizedCorrectedPrc,
        ): MemberIdentityDecision {
            /** @var LegacyIdentityCandidate $lockedCandidate */
            $lockedCandidate = LegacyIdentityCandidate::query()
                ->whereKey($candidate->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCandidate->pending_review_decision_id !== null) {
                throw ValidationException::withMessages([
                    'decision_outcome' => 'A changed identity decision is already pending independent review for this candidate. Review the pending change before recording another decision.',
                ]);
            }

            $targetMember = null;

            if ($targetMemberId !== null) {
                $targetMember = Member::query()
                    ->with(['signInAccount.permissions'])
                    ->whereKey($targetMemberId)
                    ->lockForUpdate()
                    ->first();

                if (! $targetMember instanceof Member) {
                    throw ValidationException::withMessages([
                        'target_member_id' => 'The selected operational Member record could not be found.',
                    ]);
                }
            }

            $this->validateOutcomeInvariants(
                candidate: $lockedCandidate,
                outcome: $outcome,
                targetMember: $targetMember,
                correctedPmaNumber: $normalizedCorrectedPma,
                correctedPrcNumber: $normalizedCorrectedPrc,
            );

            $sourceReferences = $this->classifier->buildSourceReferencesSnapshot($lockedCandidate, $targetMember);
            $latestSequence = (int) (MemberIdentityDecision::query()
                ->where('identity_candidate_id', $lockedCandidate->id)
                ->max('decision_sequence') ?? 0);
            $nextSequence = $latestSequence + 1;
            $supersedesDecisionId = $lockedCandidate->active_decision_id;
            $isChangedDecision = $supersedesDecisionId !== null;
            $occurredAt = CarbonImmutable::now('UTC');

            $decision = MemberIdentityDecision::query()->create([
                'identity_candidate_id' => $lockedCandidate->id,
                'decision_sequence' => $nextSequence,
                'supersedes_decision_id' => $supersedesDecisionId,
                'identity_classification' => $classification,
                'decision_outcome' => $outcome,
                'target_member_id' => $targetMember?->id,
                'corrected_pma_number' => $normalizedCorrectedPma,
                'corrected_prc_number' => $normalizedCorrectedPrc,
                'actor_user_id' => $actor->id,
                'decided_at' => $occurredAt,
                'rationale' => $normalizedRationale,
                'evidence_reference' => $normalizedEvidence,
                'source_references' => $sourceReferences,
                'requires_review' => $isChangedDecision,
                'review_status' => $isChangedDecision
                    ? MemberIdentityDecisionReviewStatus::PendingReview
                    : MemberIdentityDecisionReviewStatus::Approved,
            ]);

            if ($isChangedDecision) {
                $lockedCandidate->pending_review_decision_id = $decision->id;
                $lockedCandidate->resolution_status = MemberIdentityResolutionStatus::PendingDecisionReview;
                $lockedCandidate->save();

                return $decision;
            }

            $lockedCandidate->identity_classification = $classification;
            $lockedCandidate->resolution_status = $outcome->resultingResolutionStatus();
            $lockedCandidate->active_decision_id = $decision->id;
            $lockedCandidate->save();

            return $decision;
        });
    }

    private function validateOutcomeInvariants(
        LegacyIdentityCandidate $candidate,
        MemberIdentityDecisionOutcome $outcome,
        ?Member $targetMember,
        ?string $correctedPmaNumber,
        ?string $correctedPrcNumber,
    ): void {
        if ($outcome === MemberIdentityDecisionOutcome::ConfirmDualRole) {
            if (! $targetMember instanceof Member) {
                throw ValidationException::withMessages([
                    'target_member_id' => 'Select the operational Member record for dual-role verification.',
                ]);
            }

            $signInAccount = $targetMember->signInAccount;
            $hasStaffPermission = $signInAccount !== null && $signInAccount->permissions->isNotEmpty();

            if (! $hasStaffPermission) {
                throw ValidationException::withMessages([
                    'target_member_id' => 'Dual-role confirmation requires an operational Member whose linked Sign-in account holds at least one Staff permission.',
                ]);
            }

            return;
        }

        if ($outcome !== MemberIdentityDecisionOutcome::AuthorizeNonconflictingMapping) {
            return;
        }

        if (! $targetMember instanceof Member) {
            throw ValidationException::withMessages([
                'target_member_id' => 'Select a target operational Member for the nonconflicting mapping.',
            ]);
        }

        if ($targetMember->standing->isClosed()) {
            throw ValidationException::withMessages([
                'target_member_id' => 'Cannot authorize a mapping onto a closed (deceased) Member record.',
            ]);
        }

        $sameProvenanceMember = Member::query()
            ->where('legacy_source_dataset', $candidate->legacy_source_dataset)
            ->where('legacy_source_collection', $candidate->legacy_source_collection)
            ->where('legacy_source_record_ref', $candidate->legacy_source_record_ref)
            ->first();

        if ($sameProvenanceMember instanceof Member && $sameProvenanceMember->id !== $targetMember->id) {
            throw ValidationException::withMessages([
                'target_member_id' => 'This source reference is already bound to another existing operational Member. Merging existing Member accounts remains held until GATE-05.',
            ]);
        }

        $effectivePma = $correctedPmaNumber !== null
            ? $this->classifier->normalizeIdentifier($correctedPmaNumber)
            : $this->classifier->normalizeIdentifier($candidate->pma_number);

        if ($effectivePma !== null) {
            $conflictingPmaMember = Member::query()
                ->whereKeyNot($targetMember->id)
                ->whereRaw('LOWER(BTRIM(pma_number)) = ?', [$effectivePma])
                ->first();

            if ($conflictingPmaMember instanceof Member) {
                throw ValidationException::withMessages([
                    'corrected_pma_number' => sprintf(
                        'PMA number collides with existing operational Member #%d (%s). Supply a nonconflicting corrected PMA number or hold the case for separate identities / GATE-05.',
                        $conflictingPmaMember->id,
                        $conflictingPmaMember->fullName(),
                    ),
                ]);
            }
        }

        $effectivePrc = $correctedPrcNumber !== null
            ? $this->classifier->normalizeIdentifier($correctedPrcNumber)
            : $this->classifier->normalizeIdentifier($candidate->prc_number);

        if ($effectivePrc !== null) {
            $conflictingPrcMember = Member::query()
                ->whereKeyNot($targetMember->id)
                ->whereRaw('LOWER(BTRIM(prc_number)) = ?', [$effectivePrc])
                ->first();

            if ($conflictingPrcMember instanceof Member) {
                throw ValidationException::withMessages([
                    'corrected_prc_number' => sprintf(
                        'PRC number collides with existing operational Member #%d (%s). Supply a nonconflicting corrected PRC number or hold the case for separate identities / GATE-05.',
                        $conflictingPrcMember->id,
                        $conflictingPrcMember->fullName(),
                    ),
                ]);
            }
        }
    }
}
