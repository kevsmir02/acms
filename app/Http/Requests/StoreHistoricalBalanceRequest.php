<?php

namespace App\Http\Requests;

use App\Enums\ObligationProvenanceSource;
use App\Models\Obligation;
use App\Rules\ExactMoneyAmount;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreHistoricalBalanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('encodeBalance', Obligation::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $assignedDateUnknown = filter_var(
            $this->input('assigned_date_unknown', false),
            FILTER_VALIDATE_BOOLEAN,
        );

        $this->merge([
            'assigned_date_unknown' => $assignedDateUnknown,
            'covered_period_label' => is_string($this->input('covered_period_label'))
                ? trim($this->input('covered_period_label'))
                : $this->input('covered_period_label'),
            'provenance_notes' => $this->normalizeOptionalString($this->input('provenance_notes')),
            'assigned_at' => $this->normalizeOptionalString($this->input('assigned_at')),
            'legacy_source_dataset' => $this->normalizeOptionalString($this->input('legacy_source_dataset')),
            'legacy_source_collection' => $this->normalizeOptionalString($this->input('legacy_source_collection')),
            'legacy_source_record_ref' => $this->normalizeOptionalString($this->input('legacy_source_record_ref')),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'member_id' => ['required', 'integer', 'exists:members,id'],
            'balance_definition_id' => ['required', 'integer', 'exists:balance_definitions,id'],
            'amount_owed' => ['required', new ExactMoneyAmount(allowZero: false, allowNegative: false)],
            'covered_period_label' => ['required', 'string', 'max:128'],
            'provenance_source' => ['required', 'string', Rule::in(ObligationProvenanceSource::values())],
            'provenance_notes' => ['nullable', 'string', 'max:1000'],
            'assigned_date_unknown' => ['required', 'boolean'],
            'assigned_at' => ['nullable', 'date'],
            'legacy_source_dataset' => ['nullable', 'string', 'max:128'],
            'legacy_source_collection' => ['nullable', 'string', 'max:128'],
            'legacy_source_record_ref' => ['nullable', 'string', 'max:128'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $assignedDateUnknown = (bool) $this->input('assigned_date_unknown', false);
            $assignedAt = $this->input('assigned_at');

            if ($assignedDateUnknown && $assignedAt !== null) {
                $validator->errors()->add(
                    'assigned_at',
                    'Leave assigned timestamp empty when marking the original assignment date as unknown.',
                );
            }

            if (! $assignedDateUnknown && $assignedAt === null) {
                $validator->errors()->add(
                    'assigned_at',
                    'Provide an explicit assigned timestamp or mark the assignment date as unknown.',
                );
            }

            $triple = [
                $this->input('legacy_source_dataset'),
                $this->input('legacy_source_collection'),
                $this->input('legacy_source_record_ref'),
            ];
            $presentCount = count(array_filter($triple, static fn (mixed $value): bool => is_string($value) && $value !== ''));

            if ($presentCount > 0 && $presentCount < 3) {
                $validator->errors()->add(
                    'legacy_source_dataset',
                    'Provide all three legacy source reference fields together or leave all three blank.',
                );
            }
        });
    }

    /**
     * @return array{
     *     member_id: int,
     *     balance_definition_id: int,
     *     amount_owed: Money,
     *     covered_period_label: string,
     *     provenance_source: ObligationProvenanceSource,
     *     provenance_notes: string|null,
     *     assigned_at: CarbonImmutable|null,
     *     assigned_date_unknown: bool,
     *     legacy_source_dataset: string|null,
     *     legacy_source_collection: string|null,
     *     legacy_source_record_ref: string|null,
     * }
     */
    public function balancePayload(): array
    {
        /** @var array{
         *     member_id: int|string,
         *     balance_definition_id: int|string,
         *     amount_owed: string|int,
         *     covered_period_label: string,
         *     provenance_source: string,
         *     provenance_notes?: string|null,
         *     assigned_date_unknown: bool,
         *     assigned_at?: string|null,
         *     legacy_source_dataset?: string|null,
         *     legacy_source_collection?: string|null,
         *     legacy_source_record_ref?: string|null,
         * } $validated
         */
        $validated = $this->validated();

        $assignedDateUnknown = (bool) $validated['assigned_date_unknown'];
        $assignedAt = ! $assignedDateUnknown && isset($validated['assigned_at'])
            ? CarbonImmutable::parse($validated['assigned_at'], 'Asia/Manila')->utc()
            : null;

        return [
            'member_id' => (int) $validated['member_id'],
            'balance_definition_id' => (int) $validated['balance_definition_id'],
            'amount_owed' => Money::fromDecimalString((string) $validated['amount_owed']),
            'covered_period_label' => $validated['covered_period_label'],
            'provenance_source' => ObligationProvenanceSource::from($validated['provenance_source']),
            'provenance_notes' => $validated['provenance_notes'] ?? null,
            'assigned_at' => $assignedAt,
            'assigned_date_unknown' => $assignedDateUnknown,
            'legacy_source_dataset' => $validated['legacy_source_dataset'] ?? null,
            'legacy_source_collection' => $validated['legacy_source_collection'] ?? null,
            'legacy_source_record_ref' => $validated['legacy_source_record_ref'] ?? null,
        ];
    }

    private function normalizeOptionalString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
