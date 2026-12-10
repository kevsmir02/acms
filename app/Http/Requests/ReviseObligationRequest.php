<?php

namespace App\Http\Requests;

use App\Enums\FeeScheduleComponentType;
use App\Models\Obligation;
use App\Rules\ExactMoneyAmount;
use App\Support\Money\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ReviseObligationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Obligation::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $approvalRef = $this->input('external_approval_reference');

        $this->merge([
            'reason' => is_string($this->input('reason')) ? trim($this->input('reason')) : $this->input('reason'),
            'external_approval_reference' => is_string($approvalRef) && trim($approvalRef) !== ''
                ? trim($approvalRef)
                : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount_owed' => ['nullable', new ExactMoneyAmount(allowZero: true, allowNegative: false)],
            'components' => ['nullable', 'array', 'min:1', 'max:20'],
            'components.*.component_type' => ['required_with:components', 'string', Rule::in(FeeScheduleComponentType::values())],
            'components.*.label' => ['required_with:components', 'string', 'max:160'],
            'components.*.amount' => ['required_with:components', new ExactMoneyAmount(allowZero: true, allowNegative: false)],
            'components.*.is_exempt' => ['sometimes', 'boolean'],
            'reason' => ['required', 'string', 'max:1000'],
            'external_approval_reference' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $components = $this->input('components');

            if (! is_array($components)) {
                return;
            }

            foreach ($components as $index => $component) {
                if (! is_array($component)) {
                    continue;
                }

                $typeValue = is_string($component['component_type'] ?? null) ? $component['component_type'] : '';
                $type = FeeScheduleComponentType::tryFrom($typeValue);
                $isExempt = filter_var($component['is_exempt'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $money = Money::tryFromInput($component['amount'] ?? null);

                if ($isExempt && $type === FeeScheduleComponentType::AdditionalFee) {
                    $validator->errors()->add(
                        sprintf('components.%d.is_exempt', $index),
                        'Additional fee components cannot be marked as annual dues exemptions.',
                    );
                }

                if ($isExempt && $money !== null && ! $money->isZero()) {
                    $validator->errors()->add(
                        sprintf('components.%d.amount', $index),
                        'An exempt component must have an amount of 0.00.',
                    );
                }
            }
        });
    }

    /**
     * @return array{
     *     amount_owed: Money|null,
     *     components: list<array{componentType: string, label: string, amount: string, isExempt: bool, sortOrder: int}>|null,
     *     reason: string,
     *     external_approval_reference: string|null,
     * }
     */
    public function revisionPayload(): array
    {
        /** @var array{
         *     amount_owed?: string|int|null,
         *     components?: list<array{component_type: string, label: string, amount: string|int, is_exempt?: bool}>|null,
         *     reason: string,
         *     external_approval_reference?: string|null,
         * } $validated
         */
        $validated = $this->validated();

        $components = null;

        if (isset($validated['components'])) {
            $components = [];

            foreach ($validated['components'] as $index => $item) {
                $amount = Money::fromDecimalString((string) $item['amount']);
                $components[] = [
                    'componentType' => $item['component_type'],
                    'label' => trim($item['label']),
                    'amount' => $amount->toDecimalString(),
                    'isExempt' => (bool) ($item['is_exempt'] ?? false),
                    'sortOrder' => $index,
                ];
            }
        }

        $amountOwed = isset($validated['amount_owed'])
            ? Money::fromDecimalString((string) $validated['amount_owed'])
            : null;

        return [
            'amount_owed' => $amountOwed,
            'components' => $components,
            'reason' => $validated['reason'],
            'external_approval_reference' => $validated['external_approval_reference'] ?? null,
        ];
    }
}
