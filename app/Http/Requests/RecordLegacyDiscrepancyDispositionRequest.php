<?php

namespace App\Http\Requests;

use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Models\LegacyReconciliationDiscrepancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RecordLegacyDiscrepancyDispositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('recordDisposition', LegacyReconciliationDiscrepancy::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $rationale = $this->input('rationale');
        $reference = $this->input('external_authority_reference');

        $this->merge([
            'rationale' => is_string($rationale) ? trim($rationale) : '',
            'external_authority_reference' => is_string($reference) && trim($reference) !== ''
                ? trim($reference)
                : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'classification' => [
                'required',
                'string',
                Rule::in([
                    LegacyDiscrepancyClassification::SourceGap->value,
                    LegacyDiscrepancyClassification::ConversionDefect->value,
                ]),
            ],
            'disposition_status' => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (LegacyDiscrepancyDispositionStatus $status): string => $status->value,
                    LegacyDiscrepancyDispositionStatus::cases(),
                )),
            ],
            'rationale' => ['required', 'string', 'max:2000'],
            'external_authority_reference' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $classification = $this->input('classification');
            $status = $this->input('disposition_status');

            if (
                $classification === LegacyDiscrepancyClassification::ConversionDefect->value
                && in_array(
                    $status,
                    [
                        LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                        LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded->value,
                    ],
                    true,
                )
            ) {
                $validator->errors()->add(
                    'disposition_status',
                    sprintf(
                        'A conversion_defect cannot be disposed as %s (Q25 requires resolving rewrite or staging defects rather than accepting or excluding them as historical source gaps).',
                        (string) $status,
                    ),
                );
            }
        });
    }

    public function classification(): LegacyDiscrepancyClassification
    {
        return LegacyDiscrepancyClassification::from((string) $this->validated('classification'));
    }

    public function dispositionStatus(): LegacyDiscrepancyDispositionStatus
    {
        return LegacyDiscrepancyDispositionStatus::from((string) $this->validated('disposition_status'));
    }

    public function rationale(): string
    {
        return (string) $this->validated('rationale');
    }

    public function externalAuthorityReference(): ?string
    {
        $value = $this->validated('external_authority_reference');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
