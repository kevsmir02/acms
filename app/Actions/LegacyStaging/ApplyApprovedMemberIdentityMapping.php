<?php

namespace App\Actions\LegacyStaging;

use App\Enums\MemberAdminEventType;
use App\Enums\MemberIdentityDecisionOutcome;
use App\Enums\MemberIdentityDecisionReviewStatus;
use App\Enums\MemberIdentityResolutionStatus;
use App\Models\LegacyIdentityCandidate;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\MemberIdentityDecision;
use App\Models\User;
use App\Support\LegacyStaging\MemberIdentityConflictClassifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApplyApprovedMemberIdentityMapping
{
    public function __construct(
        private readonly MemberIdentityConflictClassifier $classifier,
    ) {}

    public function execute(
        User $actor,
        LegacyIdentityCandidate $candidate,
    ): MemberIdentityDecision {
        return DB::transaction(function () use ($actor, $candidate): MemberIdentityDecision {
            /** @var LegacyIdentityCandidate $lockedCandidate */
            $lockedCandidate = LegacyIdentityCandidate::query()
                ->whereKey($candidate->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCandidate->pending_review_decision_id !== null) {
                throw ValidationException::withMessages([
                    'mapping' => 'Cannot apply operational identity mapping while a changed decision is pending independent review.',
                ]);
            }

            if ($lockedCandidate->active_decision_id === null) {
                throw ValidationException::withMessages([
                    'mapping' => 'Record and authorize a nonconflicting identity decision before applying an operational mapping.',
                ]);
            }

            /** @var MemberIdentityDecision $activeDecision */
            $activeDecision = MemberIdentityDecision::query()
                ->whereKey($lockedCandidate->active_decision_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $activeDecision->decision_outcome !== MemberIdentityDecisionOutcome::AuthorizeNonconflictingMapping
                || $activeDecision->review_status !== MemberIdentityDecisionReviewStatus::Approved
            ) {
                throw ValidationException::withMessages([
                    'mapping' => 'Only an approved authorize_nonconflicting_mapping decision can be applied operationally.',
                ]);
            }

            if ($activeDecision->applied_at !== null || $activeDecision->is_active_application) {
                throw ValidationException::withMessages([
                    'mapping' => 'This approved identity mapping has already been applied operationally.',
                ]);
            }

            if ($activeDecision->target_member_id === null) {
                throw ValidationException::withMessages([
                    'mapping' => 'Approved mapping decision is missing a target operational Member.',
                ]);
            }

            $this->acquireIdentifierAdvisoryLocks(
                $activeDecision->corrected_pma_number ?? $lockedCandidate->pma_number,
                $activeDecision->corrected_prc_number ?? $lockedCandidate->prc_number,
            );

            /** @var Member|null $targetMember */
            $targetMember = Member::query()
                ->whereKey($activeDecision->target_member_id)
                ->lockForUpdate()
                ->first();

            if (! $targetMember instanceof Member) {
                throw ValidationException::withMessages([
                    'mapping' => 'Target operational Member record could not be found.',
                ]);
            }

            if ($targetMember->standing->isClosed()) {
                throw ValidationException::withMessages([
                    'mapping' => 'Cannot apply an operational mapping onto a closed (deceased) Member record.',
                ]);
            }

            $sameProvenanceMember = Member::query()
                ->where('legacy_source_dataset', $lockedCandidate->legacy_source_dataset)
                ->where('legacy_source_collection', $lockedCandidate->legacy_source_collection)
                ->where('legacy_source_record_ref', $lockedCandidate->legacy_source_record_ref)
                ->lockForUpdate()
                ->first();

            if ($sameProvenanceMember instanceof Member && $sameProvenanceMember->id !== $targetMember->id) {
                throw ValidationException::withMessages([
                    'mapping' => 'Source provenance already belongs to another existing operational Member. Merging existing Member accounts remains held until GATE-05.',
                ]);
            }

            $effectivePma = $activeDecision->corrected_pma_number !== null
                ? $this->classifier->normalizeIdentifier($activeDecision->corrected_pma_number)
                : $this->classifier->normalizeIdentifier($lockedCandidate->pma_number);

            if ($effectivePma !== null) {
                $conflictingPmaMember = Member::query()
                    ->whereKeyNot($targetMember->id)
                    ->whereRaw('LOWER(BTRIM(pma_number)) = ?', [$effectivePma])
                    ->lockForUpdate()
                    ->first();

                if ($conflictingPmaMember instanceof Member) {
                    throw ValidationException::withMessages([
                        'mapping' => sprintf(
                            'Cannot apply mapping: PMA number conflicts with existing operational Member #%d (%s).',
                            $conflictingPmaMember->id,
                            $conflictingPmaMember->fullName(),
                        ),
                    ]);
                }

                $conflictingAppliedCandidate = MemberIdentityDecision::query()
                    ->where('is_active_application', true)
                    ->where('identity_candidate_id', '!=', $lockedCandidate->id)
                    ->where('target_member_id', '!=', $targetMember->id)
                    ->whereRaw('LOWER(BTRIM(corrected_pma_number)) = ?', [$effectivePma])
                    ->exists();

                if ($conflictingAppliedCandidate) {
                    throw ValidationException::withMessages([
                        'mapping' => 'Cannot apply mapping: corrected PMA number was already applied to a different Member by another identity decision.',
                    ]);
                }
            }

            $effectivePrc = $activeDecision->corrected_prc_number !== null
                ? $this->classifier->normalizeIdentifier($activeDecision->corrected_prc_number)
                : $this->classifier->normalizeIdentifier($lockedCandidate->prc_number);

            if ($effectivePrc !== null) {
                $conflictingPrcMember = Member::query()
                    ->whereKeyNot($targetMember->id)
                    ->whereRaw('LOWER(BTRIM(prc_number)) = ?', [$effectivePrc])
                    ->lockForUpdate()
                    ->first();

                if ($conflictingPrcMember instanceof Member) {
                    throw ValidationException::withMessages([
                        'mapping' => sprintf(
                            'Cannot apply mapping: PRC number conflicts with existing operational Member #%d (%s).',
                            $conflictingPrcMember->id,
                            $conflictingPrcMember->fullName(),
                        ),
                    ]);
                }

                $conflictingAppliedCandidate = MemberIdentityDecision::query()
                    ->where('is_active_application', true)
                    ->where('identity_candidate_id', '!=', $lockedCandidate->id)
                    ->where('target_member_id', '!=', $targetMember->id)
                    ->whereRaw('LOWER(BTRIM(corrected_prc_number)) = ?', [$effectivePrc])
                    ->exists();

                if ($conflictingAppliedCandidate) {
                    throw ValidationException::withMessages([
                        'mapping' => 'Cannot apply mapping: corrected PRC number was already applied to a different Member by another identity decision.',
                    ]);
                }
            }

            $appliedAt = CarbonImmutable::now('UTC');
            $changedFields = [];
            $priorValues = [];
            $newValues = [];

            if (
                $activeDecision->corrected_pma_number !== null
                && $targetMember->pma_number !== $activeDecision->corrected_pma_number
            ) {
                $priorValues['pma_number'] = $targetMember->pma_number;
                $newValues['pma_number'] = $activeDecision->corrected_pma_number;
                $targetMember->pma_number = $activeDecision->corrected_pma_number;
                $changedFields[] = 'pma_number';
            }

            if (
                $activeDecision->corrected_prc_number !== null
                && $targetMember->prc_number !== $activeDecision->corrected_prc_number
            ) {
                $priorValues['prc_number'] = $targetMember->prc_number;
                $newValues['prc_number'] = $activeDecision->corrected_prc_number;
                $targetMember->prc_number = $activeDecision->corrected_prc_number;
                $changedFields[] = 'prc_number';
            }

            $adminEventId = null;

            if ($changedFields !== []) {
                $targetMember->save();

                $adminEvent = MemberAdminEvent::query()->create([
                    'actor_user_id' => $actor->id,
                    'member_id' => $targetMember->id,
                    'event_type' => MemberAdminEventType::Updated,
                    'occurred_at' => $appliedAt,
                    'changed_fields' => $changedFields,
                    'prior_values' => $priorValues,
                    'new_values' => $newValues,
                    'external_approval_reference' => $activeDecision->evidence_reference ?? sprintf('IDENTITY-DECISION-%d', $activeDecision->id),
                    'change_reason' => sprintf(
                        'Applied approved nonconflicting identity mapping decision #%d (source %s/%s/%s): %s',
                        $activeDecision->id,
                        $lockedCandidate->legacy_source_dataset,
                        $lockedCandidate->legacy_source_collection,
                        $lockedCandidate->legacy_source_record_ref,
                        $activeDecision->rationale,
                    ),
                    'is_protected_change' => true,
                ]);
                $adminEventId = $adminEvent->id;
            }

            $lockedCandidate->resolved_member_id = $targetMember->id;
            $lockedCandidate->resolution_status = MemberIdentityResolutionStatus::MappingApplied;
            $lockedCandidate->save();

            $activeDecision->applied_at = $appliedAt;
            $activeDecision->applied_by_user_id = $actor->id;
            $activeDecision->is_active_application = true;
            $activeDecision->application_snapshot = [
                'target_member_id' => (string) $targetMember->id,
                'changed_member_fields' => $changedFields,
                'prior_member_values' => $priorValues,
                'new_member_values' => $newValues,
                'member_admin_event_id' => $adminEventId !== null ? (string) $adminEventId : null,
                'sign_in_account_touched' => false,
                'existing_account_merged' => false,
                'obligations_duplicated' => 0,
            ];
            $activeDecision->save();

            return $activeDecision;
        });
    }

    private function acquireIdentifierAdvisoryLocks(?string $pmaNumber, ?string $prcNumber): void
    {
        $keys = [];
        $normalizedPma = $this->classifier->normalizeIdentifier($pmaNumber);
        $normalizedPrc = $this->classifier->normalizeIdentifier($prcNumber);

        if ($normalizedPma !== null) {
            $keys[] = 'm5:pma:'.$normalizedPma;
        }

        if ($normalizedPrc !== null) {
            $keys[] = 'm5:prc:'.$normalizedPrc;
        }

        sort($keys);

        foreach ($keys as $key) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
        }
    }
}
