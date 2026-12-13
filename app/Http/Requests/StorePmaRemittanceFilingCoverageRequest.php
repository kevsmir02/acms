<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Rules\ExactMoneyAmount;
use App\Support\Money\Money;
use App\Support\Pma\PmaStringNormalizer;
use Illuminate\Foundation\Http\FormRequest;

class StorePmaRemittanceFilingCoverageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->hasPermission(Permission::RecordPmaRemittanceFilings);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'obligation_id' => $this->normalizeOptionalInt($this->input('obligation_id')),
            'confirmed_payment_id' => $this->normalizeOptionalInt($this->input('confirmed_payment_id')),
            'adjusts_coverage_id' => $this->normalizeOptionalInt($this->input('adjusts_coverage_id')),
            'reported_line_reference' => is_string($this->input('reported_line_reference'))
                ? trim($this->input('reported_line_reference'))
                : $this->input('reported_line_reference'),
            'reported_remittance_amount' => is_string($this->input('reported_remittance_amount'))
                ? trim($this->input('reported_remittance_amount'))
                : $this->input('reported_remittance_amount'),
            'coverage_notes' => PmaStringNormalizer::optionalString($this->input('coverage_notes')),
            'idempotency_key' => PmaStringNormalizer::optionalString($this->input('idempotency_key')),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'obligation_id' => ['required', 'integer', 'min:1'],
            'confirmed_payment_id' => ['nullable', 'integer', 'min:1'],
            'adjusts_coverage_id' => ['nullable', 'integer', 'min:1'],
            'reported_line_reference' => ['required', 'string', 'max:128'],
            'reported_remittance_amount' => ['required', new ExactMoneyAmount(allowZero: true)],
            'coverage_notes' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'obligation_id.required' => 'Select the covered member obligation period.',
            'reported_line_reference.required' => 'Enter the reported line or row reference from the filed PMA remittance report.',
            'reported_remittance_amount.required' => 'Enter the remitted amount shown on the filed PMA remittance report.',
        ];
    }

    public function obligationId(): int
    {
        return (int) $this->validated('obligation_id');
    }

    public function confirmedPaymentId(): ?int
    {
        $value = $this->validated('confirmed_payment_id');

        return is_int($value) ? $value : null;
    }

    public function adjustsCoverageId(): ?int
    {
        $value = $this->validated('adjusts_coverage_id');

        return is_int($value) ? $value : null;
    }

    public function reportedLineReference(): string
    {
        return (string) $this->validated('reported_line_reference');
    }

    public function reportedRemittanceAmount(): Money
    {
        return Money::fromDecimalString((string) $this->validated('reported_remittance_amount'));
    }

    public function coverageNotes(): ?string
    {
        $value = $this->validated('coverage_notes');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function idempotencyKey(): ?string
    {
        $value = $this->validated('idempotency_key');

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function normalizeOptionalInt(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            if ($trimmed === '') {
                return null;
            }

            if (ctype_digit($trimmed)) {
                return (int) $trimmed;
            }
        }

        return $value;
    }
}
