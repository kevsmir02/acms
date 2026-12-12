<?php

namespace App\Http\Requests\Concerns;

use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\SocietyDesignation;
use App\Models\FeeSchedule;
use App\Models\MembershipClassification;
use App\Rules\ExactMoneyAmount;
use App\Support\Money\InvalidMoneyAmountException;
use App\Support\Money\Money;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait ValidatesFeeSchedulePayload
{
    abstract protected function existingFeeScheduleForValidation(): ?FeeSchedule;

    protected function prepareFeeScheduleInputs(): void
    {
        $name = $this->input('name');
        $description = $this->input('description');
        $fiscalYearId = $this->input('fiscal_year_id');
        $classificationId = $this->input('membership_classification_id');
        $targetDesignation = $this->input('target_designation');
        $exemptionRuleLabel = $this->input('exemption_rule_label');
        $exemptionNotes = $this->input('exemption_notes');
        $effectiveFrom = $this->input('effective_from');
        $effectiveUntil = $this->input('effective_until');
        $evidenceReference = $this->input('evidence_reference');
        $components = $this->input('components');

        $normalizedDescription = is_string($description) ? trim($description) : $description;
        $normalizedTargetDesignation = is_string($targetDesignation) ? trim($targetDesignation) : $targetDesignation;
        $normalizedRuleLabel = is_string($exemptionRuleLabel) ? trim($exemptionRuleLabel) : $exemptionRuleLabel;
        $normalizedNotes = is_string($exemptionNotes) ? trim($exemptionNotes) : $exemptionNotes;
        $normalizedEffectiveFrom = is_string($effectiveFrom) ? trim($effectiveFrom) : $effectiveFrom;
        $normalizedEffectiveUntil = is_string($effectiveUntil) ? trim($effectiveUntil) : $effectiveUntil;
        $normalizedEvidenceReference = is_string($evidenceReference) ? trim($evidenceReference) : $evidenceReference;

        $normalizedComponents = $components;

        if (is_array($components)) {
            $normalizedComponents = array_values(array_map(static function (mixed $item): mixed {
                if (! is_array($item)) {
                    return $item;
                }

                $componentType = $item['component_type'] ?? null;
                $label = $item['label'] ?? null;
                $amount = $item['amount'] ?? null;

                return [
                    'component_type' => is_string($componentType) ? trim($componentType) : $componentType,
                    'label' => is_string($label) ? trim($label) : $label,
                    'amount' => is_string($amount) ? trim($amount) : $amount,
                    'is_exempt' => filter_var($item['is_exempt'] ?? false, FILTER_VALIDATE_BOOL),
                ];
            }, $components));
        }

        $this->merge([
            'name' => is_string($name) ? trim($name) : $name,
            'description' => $normalizedDescription === '' ? null : $normalizedDescription,
            'fiscal_year_id' => $fiscalYearId === '' ? null : $fiscalYearId,
            'membership_classification_id' => $classificationId === '' ? null : $classificationId,
            'target_designation' => $normalizedTargetDesignation === '' ? null : $normalizedTargetDesignation,
            'exemption_rule_label' => $normalizedRuleLabel === '' ? null : $normalizedRuleLabel,
            'exemption_notes' => $normalizedNotes === '' ? null : $normalizedNotes,
            'effective_from' => $normalizedEffectiveFrom === '' ? null : $normalizedEffectiveFrom,
            'effective_until' => $normalizedEffectiveUntil === '' ? null : $normalizedEffectiveUntil,
            'evidence_reference' => $normalizedEvidenceReference === '' ? null : $normalizedEvidenceReference,
            'components' => $normalizedComponents,
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    protected function feeScheduleRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:500'],
            'kind' => ['required', 'string', Rule::in(FeeScheduleKind::values())],
            'fiscal_year_id' => ['nullable', 'integer', 'exists:fiscal_years,id'],
            'membership_classification_id' => ['nullable', 'integer', 'exists:membership_classifications,id'],
            'target_designation' => ['nullable', 'string', Rule::in([SocietyDesignation::PastPresident->value])],
            'exemption_rule_label' => ['nullable', 'string', 'max:160'],
            'exemption_notes' => ['nullable', 'string', 'max:500'],
            'effective_from' => ['nullable', 'date_format:Y-m-d'],
            'effective_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
            'evidence_reference' => ['nullable', 'string', 'max:255'],
            'components' => ['required', 'array', 'min:1', 'max:20'],
            'components.*.component_type' => ['required', 'string', Rule::in(FeeScheduleComponentType::values())],
            'components.*.label' => ['required', 'string', 'max:120'],
            'components.*.amount' => ['required', new ExactMoneyAmount(allowZero: true, allowNegative: false)],
            'components.*.is_exempt' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'target_designation.in' => 'Only Past President designation targeting is supported. Officer designation schedules and overlaps remain held pending GATE-04.',
            'effective_until.after_or_equal' => 'Effective until date must be on or after the effective from date.',
        ];
    }

    /** @return array<int, callable(Validator): void> */
    protected function feeScheduleAfterValidators(): array
    {
        return [
            function (Validator $validator): void {
                $existing = $this->existingFeeScheduleForValidation();
                $name = $this->input('name');
                $fiscalYearId = $this->input('fiscal_year_id');
                $resolvedFiscalYearId = is_numeric($fiscalYearId) ? (int) $fiscalYearId : null;

                if (is_string($name) && $name !== '') {
                    $duplicateQuery = FeeSchedule::query()
                        ->whereRaw('LOWER(BTRIM(name)) = LOWER(BTRIM(?))', [$name]);

                    if ($resolvedFiscalYearId === null) {
                        $duplicateQuery->whereNull('fiscal_year_id');
                    } else {
                        $duplicateQuery->where('fiscal_year_id', $resolvedFiscalYearId);
                    }

                    if ($existing !== null) {
                        $duplicateQuery->where('id', '!=', $existing->id);
                    }

                    if ($duplicateQuery->exists()) {
                        $validator->errors()->add('name', 'A fee schedule with this name already exists for the selected fiscal year.');
                    }
                }

                $classificationId = $this->input('membership_classification_id');
                $resolvedClassificationId = is_numeric($classificationId) ? (int) $classificationId : null;

                if ($resolvedClassificationId !== null && ! $validator->errors()->has('membership_classification_id')) {
                    $classification = MembershipClassification::query()->find($resolvedClassificationId);
                    $unchangedExisting = $existing !== null && $existing->membership_classification_id === $resolvedClassificationId;

                    if ($classification !== null && ! $classification->is_active && ! $unchangedExisting) {
                        $validator->errors()->add('membership_classification_id', 'Deactivated membership classifications cannot be selected for fee schedules.');
                    }
                }

                $kindValue = $this->input('kind');
                $kind = is_string($kindValue) ? FeeScheduleKind::tryFrom($kindValue) : null;
                $components = $this->input('components');

                if ($kind === null || ! is_array($components)) {
                    return;
                }

                $seenStandardTypes = [];
                $seenAdditionalLabels = [];
                $additionalCount = 0;
                $runningTotal = Money::zero();

                foreach ($components as $index => $component) {
                    if (! is_array($component)) {
                        continue;
                    }

                    $typeValue = $component['component_type'] ?? null;
                    $type = is_string($typeValue) ? FeeScheduleComponentType::tryFrom($typeValue) : null;
                    $label = is_string($component['label'] ?? null) ? $component['label'] : '';
                    $isExempt = (bool) ($component['is_exempt'] ?? false);
                    $money = Money::tryFromInput($component['amount'] ?? null);

                    if ($type === null) {
                        continue;
                    }

                    if ($type->isAnnualDuesComponent()) {
                        if (isset($seenStandardTypes[$type->value])) {
                            $validator->errors()->add("components.{$index}.component_type", 'Each annual dues component may appear only once per schedule.');
                        } else {
                            $seenStandardTypes[$type->value] = true;
                        }
                    } else {
                        $additionalCount++;

                        if ($isExempt) {
                            $validator->errors()->add("components.{$index}.is_exempt", 'Only annual dues components can be marked exempt.');
                        }

                        $canonicalLabel = mb_strtolower($label);

                        if ($canonicalLabel !== '' && isset($seenAdditionalLabels[$canonicalLabel])) {
                            $validator->errors()->add("components.{$index}.label", 'Additional fee component labels must be unique within a schedule.');
                        } elseif ($canonicalLabel !== '') {
                            $seenAdditionalLabels[$canonicalLabel] = true;
                        }
                    }

                    if ($money !== null) {
                        if ($isExempt && ! $money->isZero()) {
                            $validator->errors()->add("components.{$index}.amount", 'An exempt annual dues component must have an amount of 0.00.');
                        }

                        try {
                            $runningTotal = $runningTotal->add($money);
                        } catch (InvalidMoneyAmountException) {
                            $validator->errors()->add('components', 'The combined schedule total exceeds the maximum supported NUMERIC(12,2) amount.');
                        }
                    }
                }

                $requiresFiscalYear = $kind->requiresFiscalYear() || $seenStandardTypes !== [];
                $unchangedInactiveYearless = $existing !== null
                    && ! $existing->is_active
                    && $existing->fiscal_year_id === null
                    && $resolvedFiscalYearId === null
                    && $existing->requiresFiscalYear();

                if (
                    $requiresFiscalYear
                    && $resolvedFiscalYearId === null
                    && ! $unchangedInactiveYearless
                    && ! $validator->errors()->has('fiscal_year_id')
                ) {
                    $validator->errors()->add('fiscal_year_id', 'Select a fiscal year for schedules that include annual dues components.');
                }

                if ($kind === FeeScheduleKind::AnnualDues) {
                    foreach (FeeScheduleComponentType::annualDuesCases() as $requiredType) {
                        if (! isset($seenStandardTypes[$requiredType->value])) {
                            $validator->errors()->add('components', 'Annual dues schedules must include PMA Dues, ACMS Dues, and Mutual Aid Dues components.');

                            break;
                        }
                    }

                    if ($additionalCount > 0) {
                        $validator->errors()->add('components', 'Annual dues schedules cannot include additional new-member or special fee components.');
                    }
                }

                if ($kind === FeeScheduleKind::NewMember) {
                    foreach (FeeScheduleComponentType::annualDuesCases() as $requiredType) {
                        if (! isset($seenStandardTypes[$requiredType->value])) {
                            $validator->errors()->add('components', 'New member schedules must include PMA Dues, ACMS Dues, and Mutual Aid Dues components.');

                            break;
                        }
                    }

                    if ($additionalCount < 1) {
                        $validator->errors()->add('components', 'New member schedules must include at least one configurable additional fee component.');
                    }
                }

                if ($kind === FeeScheduleKind::SpecialAssessment && $additionalCount < 1) {
                    $validator->errors()->add('components', 'Special assessment schedules must include at least one configurable fee component.');
                }

                $targetDesignation = $this->input('target_designation');

                if (
                    is_string($targetDesignation)
                    && $targetDesignation !== ''
                    && ! $requiresFiscalYear
                    && ! $validator->errors()->has('target_designation')
                ) {
                    $validator->errors()->add('target_designation', 'Target designation applies only to schedules that include annual dues components.');
                }

                $ruleLabel = $this->input('exemption_rule_label');
                $notes = $this->input('exemption_notes');
                $hasDocumentedExemption = (is_string($ruleLabel) && trim($ruleLabel) !== '')
                    || (is_string($notes) && trim($notes) !== '');

                if (
                    $runningTotal->isZero()
                    && ! $hasDocumentedExemption
                    && ! $validator->errors()->has('components')
                ) {
                    $validator->errors()->add(
                        'exemption_rule_label',
                        'Zero-amount fee schedules require a documented exemption rule label or exemption notes.',
                    );
                }
            },
        ];
    }

    /**
     * @return array{
     *     name: string,
     *     description: string|null,
     *     kind: FeeScheduleKind,
     *     fiscal_year_id: int|null,
     *     membership_classification_id: int|null,
     *     target_designation: string|null,
     *     exemption_metadata: array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null,
     *     effective_from: string|null,
     *     effective_until: string|null,
     *     evidence_reference: string|null,
     *     components: list<array{component_type: FeeScheduleComponentType, label: string, amount: Money, is_exempt: bool}>,
     * }
     */
    public function feeScheduleAttributes(): array
    {
        /**
         * @var array{
         *     name: string,
         *     description?: string|null,
         *     kind: string,
         *     fiscal_year_id?: int|string|null,
         *     membership_classification_id?: int|string|null,
         *     target_designation?: string|null,
         *     exemption_rule_label?: string|null,
         *     exemption_notes?: string|null,
         *     effective_from?: string|null,
         *     effective_until?: string|null,
         *     evidence_reference?: string|null,
         *     components: list<array{component_type: string, label: string, amount: string|int, is_exempt: bool}>,
         * } $validated
         */
        $validated = $this->validated();

        $components = [];
        $exemptComponents = [];

        foreach ($validated['components'] as $component) {
            $type = FeeScheduleComponentType::from($component['component_type']);
            $money = Money::fromDecimalString((string) $component['amount']);
            $isExempt = (bool) $component['is_exempt'];

            if ($isExempt) {
                $exemptComponents[] = $type->value;
            }

            $components[] = [
                'component_type' => $type,
                'label' => $component['label'],
                'amount' => $money,
                'is_exempt' => $isExempt,
            ];
        }

        $ruleLabel = $validated['exemption_rule_label'] ?? null;
        $notes = $validated['exemption_notes'] ?? null;

        $exemptionMetadata = ($ruleLabel !== null || $notes !== null || $exemptComponents !== [])
            ? [
                'ruleLabel' => $ruleLabel,
                'notes' => $notes,
                'exemptComponents' => $exemptComponents,
            ]
            : null;

        return [
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'kind' => FeeScheduleKind::from($validated['kind']),
            'fiscal_year_id' => isset($validated['fiscal_year_id']) ? (int) $validated['fiscal_year_id'] : null,
            'membership_classification_id' => isset($validated['membership_classification_id']) ? (int) $validated['membership_classification_id'] : null,
            'target_designation' => $validated['target_designation'] ?? null,
            'exemption_metadata' => $exemptionMetadata,
            'effective_from' => $validated['effective_from'] ?? null,
            'effective_until' => $validated['effective_until'] ?? null,
            'evidence_reference' => $validated['evidence_reference'] ?? null,
            'components' => $components,
        ];
    }
}
