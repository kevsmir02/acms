<?php

namespace App\Actions\Finance;

use App\Enums\ObligationEventType;
use App\Enums\ObligationStatus;
use App\Models\Obligation;
use App\Models\ObligationEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DismissObligationReviewFlag
{
    public function execute(
        User $actor,
        Obligation $obligation,
        string $reason,
        ?string $externalApprovalReference = null,
    ): ObligationEvent {
        $trimmedReason = trim($reason);
        $approvalRef = $externalApprovalReference !== null && trim($externalApprovalReference) !== ''
            ? trim($externalApprovalReference)
            : null;

        /** @var ObligationEvent $event */
        $event = DB::transaction(static function () use ($actor, $obligation, $trimmedReason, $approvalRef): ObligationEvent {
            $locked = Obligation::query()
                ->whereKey($obligation->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== ObligationStatus::Active) {
                throw ValidationException::withMessages([
                    'obligation' => 'Cannot dismiss a review flag on a voided obligation.',
                ]);
            }

            if (! $locked->needs_review) {
                throw ValidationException::withMessages([
                    'obligation' => 'This obligation is not currently flagged for review.',
                ]);
            }

            $occurredAt = CarbonImmutable::now('UTC');

            $locked->needs_review = false;
            $locked->review_flagged_at = null;
            $locked->review_flag_reason = null;
            $locked->save();

            return ObligationEvent::query()->create([
                'obligation_id' => $locked->id,
                'actor_user_id' => $actor->id,
                'event_type' => ObligationEventType::ReviewDismissed,
                'occurred_at' => $occurredAt,
                'before_amount_owed' => $locked->amount_owed,
                'after_amount_owed' => $locked->amount_owed,
                'before_component_breakdown' => $locked->component_breakdown,
                'after_component_breakdown' => $locked->component_breakdown,
                'before_exemption_basis' => $locked->exemption_basis,
                'after_exemption_basis' => $locked->exemption_basis,
                'before_status' => $locked->status,
                'after_status' => $locked->status,
                'reason' => $trimmedReason,
                'external_approval_reference' => $approvalRef,
            ]);
        });

        return $event;
    }
}
