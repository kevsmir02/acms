<?php

namespace App\Actions\LegacyStaging;

use App\Enums\MemberIdentityDecisionReviewStatus;
use App\Enums\MemberIdentityResolutionStatus;
use App\Models\LegacyIdentityCandidate;
use App\Models\MemberIdentityDecision;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewChangedMemberIdentityDecision
{
    public function execute(
        User $reviewer,
        LegacyIdentityCandidate $candidate,
        MemberIdentityDecision $decision,
        bool $approve,
        string $reviewNotes,
        ?string $reviewAuthorityReference = null,
    ): MemberIdentityDecision {
        $normalizedNotes = trim($reviewNotes);
        $normalizedAuthorityRef = $reviewAuthorityReference !== null && trim($reviewAuthorityReference) !== ''
            ? trim($reviewAuthorityReference)
            : null;

        if ($normalizedNotes === '') {
            throw ValidationException::withMessages([
                'review_notes' => 'Provide review notes explaining why this changed identity decision is approved or rejected.',
            ]);
        }

        return DB::transaction(function () use (
            $reviewer,
            $candidate,
            $decision,
            $approve,
            $normalizedNotes,
            $normalizedAuthorityRef,
        ): MemberIdentityDecision {
            /** @var LegacyIdentityCandidate $lockedCandidate */
            $lockedCandidate = LegacyIdentityCandidate::query()
                ->whereKey($candidate->id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var MemberIdentityDecision $lockedDecision */
            $lockedDecision = MemberIdentityDecision::query()
                ->where('identity_candidate_id', $lockedCandidate->id)
                ->whereKey($decision->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedDecision->review_status !== MemberIdentityDecisionReviewStatus::PendingReview
                || $lockedCandidate->pending_review_decision_id !== $lockedDecision->id
            ) {
                throw ValidationException::withMessages([
                    'review_outcome' => 'This identity decision is no longer awaiting review.',
                ]);
            }

            if ($lockedDecision->actor_user_id === $reviewer->id) {
                throw ValidationException::withMessages([
                    'review_outcome' => 'A changed identity decision requires an independent reviewer; the actor who proposed the change cannot self-approve or self-review it.',
                ]);
            }

            $reviewedAt = CarbonImmutable::now('UTC');
            $lockedDecision->review_status = $approve
                ? MemberIdentityDecisionReviewStatus::Approved
                : MemberIdentityDecisionReviewStatus::Rejected;
            $lockedDecision->reviewed_by_user_id = $reviewer->id;
            $lockedDecision->reviewed_at = $reviewedAt;
            $lockedDecision->review_notes = $normalizedNotes;
            $lockedDecision->review_authority_reference = $normalizedAuthorityRef;
            $lockedDecision->save();

            if ($approve) {
                $previousActiveDecisionId = $lockedCandidate->active_decision_id;

                if ($previousActiveDecisionId !== null) {
                    $previousActive = MemberIdentityDecision::query()
                        ->whereKey($previousActiveDecisionId)
                        ->lockForUpdate()
                        ->first();

                    if ($previousActive instanceof MemberIdentityDecision && $previousActive->is_active_application) {
                        $previousActive->is_active_application = false;
                        $previousActive->save();
                    }
                }

                $lockedCandidate->active_decision_id = $lockedDecision->id;
                $lockedCandidate->pending_review_decision_id = null;
                $lockedCandidate->identity_classification = $lockedDecision->identity_classification;
                $lockedCandidate->resolution_status = $lockedDecision->decision_outcome->resultingResolutionStatus();
                $lockedCandidate->resolved_member_id = null;
                $lockedCandidate->save();

                return $lockedDecision;
            }

            $previousActive = $lockedCandidate->active_decision_id !== null
                ? MemberIdentityDecision::query()->find($lockedCandidate->active_decision_id)
                : null;

            $restoredStatus = MemberIdentityResolutionStatus::HeldForReview;

            if ($previousActive instanceof MemberIdentityDecision) {
                $restoredStatus = $previousActive->is_active_application && $lockedCandidate->resolved_member_id !== null
                    ? MemberIdentityResolutionStatus::MappingApplied
                    : $previousActive->decision_outcome->resultingResolutionStatus();
            }

            $lockedCandidate->pending_review_decision_id = null;
            $lockedCandidate->resolution_status = $restoredStatus;
            $lockedCandidate->save();

            return $lockedDecision;
        });
    }
}
