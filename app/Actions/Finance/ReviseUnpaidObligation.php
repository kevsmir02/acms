<?php

namespace App\Actions\Finance;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\ObligationEventType;
use App\Enums\ObligationStatus;
use App\Models\Obligation;
use App\Models\ObligationEvent;
use App\Models\User;
use App\Support\Money\InvalidMoneyAmountException;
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
     *     has_exemption_rule_label?: bool,
     *     exemption_rule_label?: string|null,
     *     has_exemption_notes?: bool,
     *     exemption_notes?: string|null,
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
            $beforeExemptionBasis = $locked->exemption_basis;
            $beforeStatus = $locked->status;

            if ($locked->component_breakdown !== null) {
                if ($payload['components'] === null || $payload['components'] === []) {
                    throw ValidationException::withMessages([
                        'components' => 'Provide the revised component breakdown for this assessment.',
                    ]);
                }

                try {
                    $amounts = [];

                    foreach ($payload['components'] as $component) {
                        $amounts[] = Money::fromDecimalString($component['amount']);
                    }

                    $afterAmount = Money::sum($amounts);
                } catch (InvalidMoneyAmountException) {
                    throw ValidationException::withMessages([
                        'components' => 'The combined revised total exceeds the maximum supported NUMERIC(12,2) amount.',
                    ]);
                }
                $afterBreakdown = $payload['components'];
                $afterExemptionBasis = $this->resolveComponentExemptionBasis(
                    $beforeExemptionBasis,
                    $afterBreakdown,
                    $payload,
                );
            } else {
                if ($payload['amount_owed'] === null) {
                    throw ValidationException::withMessages([
                        'amount_owed' => 'Provide the revised exact monetary amount owed.',
                    ]);
                }

                $afterAmount = $payload['amount_owed'];
                $afterBreakdown = null;
                $afterExemptionBasis = $beforeExemptionBasis;
            }

            if (
                $beforeAmount->equals($afterAmount)
                && $this->breakdownsMatch($beforeBreakdown, $afterBreakdown)
                && $this->exemptionBasesMatch($beforeExemptionBasis, $afterExemptionBasis)
            ) {
                throw ValidationException::withMessages([
                    'obligation' => 'The revised obligation matches the current amount, breakdown, and exemption basis.',
                ]);
            }

            $occurredAt = CarbonImmutable::now('UTC');

            $locked->amount_owed = $afterAmount;
            $locked->component_breakdown = $afterBreakdown;
            $locked->exemption_basis = $afterExemptionBasis;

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
                'before_exemption_basis' => $beforeExemptionBasis,
                'after_exemption_basis' => $afterExemptionBasis,
                'before_status' => $beforeStatus,
                'after_status' => $locked->status,
                'reason' => $payload['reason'],
                'external_approval_reference' => $payload['external_approval_reference'],
            ]);
        });

        return $event;
    }

    /**
     * @param  array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null  $beforeExemptionBasis
     * @param  list<array{componentType: string, label: string, amount: string, isExempt: bool, sortOrder: int}>  $afterBreakdown
     * @param  array{
     *     has_exemption_rule_label?: bool,
     *     exemption_rule_label?: string|null,
     *     has_exemption_notes?: bool,
     *     exemption_notes?: string|null,
     * }  $payload
     * @return array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null
     */
    private function resolveComponentExemptionBasis(
        ?array $beforeExemptionBasis,
        array $afterBreakdown,
        array $payload,
    ): ?array {
        $exemptComponents = [];

        foreach ($afterBreakdown as $component) {
            if ($component['isExempt'] && ! in_array($component['componentType'], $exemptComponents, true)) {
                $exemptComponents[] = $component['componentType'];
            }
        }

        $hasRuleLabel = $payload['has_exemption_rule_label'] ?? array_key_exists('exemption_rule_label', $payload);
        $hasNotes = $payload['has_exemption_notes'] ?? array_key_exists('exemption_notes', $payload);

        $submittedRuleLabel = $hasRuleLabel ? $this->normalizeOptionalText($payload['exemption_rule_label'] ?? null) : null;
        $submittedNotes = $hasNotes ? $this->normalizeOptionalText($payload['exemption_notes'] ?? null) : null;

        if ($exemptComponents === []) {
            if ($submittedRuleLabel === null && $submittedNotes === null) {
                return null;
            }

            return [
                'ruleLabel' => $submittedRuleLabel,
                'notes' => $submittedNotes,
                'exemptComponents' => [],
            ];
        }

        $ruleLabel = $hasRuleLabel
            ? $submittedRuleLabel
            : ($beforeExemptionBasis['ruleLabel'] ?? null);

        $notes = $hasNotes
            ? $submittedNotes
            : ($beforeExemptionBasis['notes'] ?? null);

        return [
            'ruleLabel' => $ruleLabel,
            'notes' => $notes,
            'exemptComponents' => $exemptComponents,
        ];
    }

    private function normalizeOptionalText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * @param  array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null  $left
     * @param  array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null  $right
     */
    private function exemptionBasesMatch(?array $left, ?array $right): bool
    {
        if ($left === null && $right === null) {
            return true;
        }

        if ($left === null || $right === null) {
            return false;
        }

        return ($left['ruleLabel'] ?? null) === ($right['ruleLabel'] ?? null)
            && ($left['notes'] ?? null) === ($right['notes'] ?? null)
            && $left['exemptComponents'] === $right['exemptComponents'];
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
