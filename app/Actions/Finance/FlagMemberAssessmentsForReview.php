<?php

namespace App\Actions\Finance;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Contracts\Members\MemberClassificationChangeHook;
use App\Enums\ObligationEventType;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Events\MemberClassificationOrDesignationChanged;
use App\Models\Obligation;
use App\Models\ObligationEvent;

class FlagMemberAssessmentsForReview implements MemberClassificationChangeHook
{
    public function __construct(
        private readonly ObligationSettlementGuard $settlementGuard,
    ) {}

    public function handle(MemberClassificationOrDesignationChanged $event): void
    {
        if (! $event->hasChanges()) {
            return;
        }

        $reason = $this->buildReason($event);

        $obligations = Obligation::query()
            ->where('member_id', $event->memberId)
            ->where('status', ObligationStatus::Active->value)
            ->whereIn('obligation_kind', [
                ObligationKind::AnnualDues->value,
                ObligationKind::NewMember->value,
                ObligationKind::SpecialAssessment->value,
            ])
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($obligations as $obligation) {
            if (! $obligation->isClassificationDerived()) {
                continue;
            }

            if ($this->settlementGuard->inspect($obligation)->hasConfirmedSettlement()) {
                continue;
            }

            $obligation->needs_review = true;
            $obligation->review_flagged_at = $event->occurredAt;
            $obligation->review_flag_reason = $reason;
            $obligation->save();

            ObligationEvent::query()->create([
                'obligation_id' => $obligation->id,
                'actor_user_id' => $event->actorUserId,
                'event_type' => ObligationEventType::ReviewFlagged,
                'occurred_at' => $event->occurredAt,
                'before_amount_owed' => $obligation->amount_owed,
                'after_amount_owed' => $obligation->amount_owed,
                'before_component_breakdown' => $obligation->component_breakdown,
                'after_component_breakdown' => $obligation->component_breakdown,
                'before_exemption_basis' => $obligation->exemption_basis,
                'after_exemption_basis' => $obligation->exemption_basis,
                'before_status' => $obligation->status,
                'after_status' => $obligation->status,
                'reason' => $reason,
                'external_approval_reference' => $event->externalApprovalReference,
            ]);
        }
    }

    private function buildReason(MemberClassificationOrDesignationChanged $event): string
    {
        if ($event->classificationChanged && $event->designationsChanged) {
            return 'Member classification and designations changed; review assessment.';
        }

        if ($event->classificationChanged) {
            return 'Member classification changed; review assessment.';
        }

        return 'Member designations changed; review assessment.';
    }
}
