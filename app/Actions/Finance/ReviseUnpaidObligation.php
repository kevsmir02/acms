<?php

namespace App\Actions\Finance;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\ObligationEventType;
use App\Enums\ObligationStatus;
use App\Models\Obligation;
use App\Models\ObligationEvent;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviseUnpaidObligation
{
    public function __construct(
        private readonly ObligationSettlementGuard $settlementGuard,
    ) {}

    /**
     * @param  array{
     *     amount_owed: Money|null,
     *     components: list<array{componentType: string, label: string, amount: string, isExempt: bool, sortOrder: int}>|null,
     *     reason: string,
     *     external_approval_reference: string|null,
     * }  $payload
     */
    public function execute(
        User $actor,
        Obligation $obligation,
        array $payload,
    ): ObligationEvent {
        /** @var ObligationEvent $event */
        $event = DB::transaction(function () use ($actor, $obligation, $payload): ObligationEvent {
            $locked = Obligation::query()
                ->whereKey($obligation->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== ObligationStatus::Active) {
                throw ValidationException::withMessages([
                    'obligation' => 'Voided obligations cannot be revised.',
                ]);
            }

            $settlementStatus = $this->settlementGuard->inspect($locked);

            if ($settlementStatus->blocksMutation()) {
                throw ValidationException::withMessages([
                    'obligation' => $settlementStatus->blockingReason()
                        ?? 'This obligation cannot be revised because payment activity exists.',
                ]);
            }

            $beforeAmount = $locked->amount_owed;
            $beforeBreakdown = $locked->component_breakdown;
            $beforeStatus = $locked->status;

            if ($locked->component_breakdown !== null) {
                if ($payload['components'] === null || $payload['components'] === []) {
                    throw ValidationException::withMessages([
                        'components' => 'Provide the revised component breakdown for this assessment.',
                    ]);
                }

                $amounts = [];

                foreach ($payload['components'] as $component) {
                    $amounts[] = Money::fromDecimalString($component['amount']);
                }

                $afterAmount = Money::sum($amounts);
                $afterBreakdown = $payload['components'];
            } else {
                if ($payload['amount_owed'] === null) {
                    throw ValidationException::withMessages([
                        'amount_owed' => 'Provide the revised exact monetary amount owed.',
                    ]);
                }

                $afterAmount = $payload['amount_owed'];
                $afterBreakdown = null;
            }

            if ($beforeAmount->equals($afterAmount) && $this->breakdownsMatch($beforeBreakdown, $afterBreakdown)) {
                throw ValidationException::withMessages([
                    'obligation' => 'The revised obligation matches the current amount and breakdown.',
                ]);
            }

            $occurredAt = CarbonImmutable::now('UTC');

            $locked->amount_owed = $afterAmount;
            $locked->component_breakdown = $afterBreakdown;

            if ($locked->needs_review) {
                $locked->needs_review = false;
                $locked->review_flagged_at = null;
                $locked->review_flag_reason = null;
            }

            $locked->save();

            return ObligationEvent::query()->create([
                'obligation_id' => $locked->id,
                'actor_user_id' => $actor->id,
                'event_type' => ObligationEventType::Revised,
                'occurred_at' => $occurredAt,
                'before_amount_owed' => $beforeAmount,
                'after_amount_owed' => $afterAmount,
                'before_component_breakdown' => $beforeBreakdown,
                'after_component_breakdown' => $afterBreakdown,
                'before_status' => $beforeStatus,
                'after_status' => $locked->status,
                'reason' => $payload['reason'],
                'external_approval_reference' => $payload['external_approval_reference'],
            ]);
        });

        return $event;
    }

    /**
     * @param  list<array{componentType: string, label: string, amount: string, isExempt: bool, sortOrder: int}>|null  $left
     * @param  list<array{componentType: string, label: string, amount: string, isExempt: bool, sortOrder: int}>|null  $right
     */
    private function breakdownsMatch(?array $left, ?array $right): bool
    {
        if ($left === null && $right === null) {
            return true;
        }

        if ($left === null || $right === null || count($left) !== count($right)) {
            return false;
        }

        foreach ($left as $index => $item) {
            $other = $right[$index];

            if (
                $item['componentType'] !== $other['componentType']
                || $item['label'] !== $other['label']
                || $item['amount'] !== $other['amount']
                || $item['isExempt'] !== $other['isExempt']
                || $item['sortOrder'] !== $other['sortOrder']
            ) {
                return false;
            }
        }

        return true;
    }
}
