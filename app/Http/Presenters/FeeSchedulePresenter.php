<?php

namespace App\Http\Presenters;

use App\Models\FeeSchedule;

class FeeSchedulePresenter
{
    /**
     * @return array{
     *     id: string,
     *     name: string,
     *     description: string|null,
     *     kind: string,
     *     kindLabel: string,
     *     fiscalYearId: string|null,
     *     fiscalYearLabel: string|null,
     *     membershipClassificationId: string|null,
     *     membershipClassificationName: string|null,
     *     membershipClassificationActive: bool|null,
     *     targetDesignation: string|null,
     *     nominalTotal: string,
     *     isActive: bool,
     *     deactivatedAt: string|null,
     *     exemptionMetadata: array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null,
     *     effectiveFrom: string|null,
     *     effectiveUntil: string|null,
     *     evidenceReference: string|null,
     *     components: list<array{
     *         id: string,
     *         componentType: string,
     *         label: string,
     *         amount: string,
     *         isExempt: bool,
     *         sortOrder: int,
     *     }>,
     * }
     */
    public static function row(FeeSchedule $schedule): array
    {
        $classification = $schedule->membershipClassification;
        $fiscalYear = $schedule->fiscalYear;

        $exemptionMetadata = $schedule->exemption_metadata === null ? null : [
            'ruleLabel' => $schedule->exemption_metadata['ruleLabel'] ?? null,
            'notes' => $schedule->exemption_metadata['notes'] ?? null,
            'exemptComponents' => $schedule->exemption_metadata['exemptComponents'] ?? [],
        ];

        $components = [];

        foreach ($schedule->components as $component) {
            $components[] = [
                'id' => (string) $component->id,
                'componentType' => $component->component_type->value,
                'label' => $component->label,
                'amount' => $component->amount->toDecimalString(),
                'isExempt' => $component->is_exempt,
                'sortOrder' => $component->sort_order,
            ];
        }

        return [
            'id' => (string) $schedule->id,
            'name' => $schedule->name,
            'description' => $schedule->description,
            'kind' => $schedule->kind->value,
            'kindLabel' => $schedule->kind->label(),
            'fiscalYearId' => $schedule->fiscal_year_id !== null ? (string) $schedule->fiscal_year_id : null,
            'fiscalYearLabel' => $fiscalYear?->label,
            'membershipClassificationId' => $schedule->membership_classification_id !== null ? (string) $schedule->membership_classification_id : null,
            'membershipClassificationName' => $classification?->name,
            'membershipClassificationActive' => $classification?->is_active,
            'targetDesignation' => $schedule->target_designation,
            'nominalTotal' => $schedule->nominal_total->toDecimalString(),
            'isActive' => $schedule->is_active,
            'deactivatedAt' => $schedule->deactivated_at?->utc()->toIso8601String(),
            'exemptionMetadata' => $exemptionMetadata,
            'effectiveFrom' => $schedule->effective_from?->toDateString(),
            'effectiveUntil' => $schedule->effective_until?->toDateString(),
            'evidenceReference' => $schedule->evidence_reference,
            'components' => $components,
        ];
    }
}
