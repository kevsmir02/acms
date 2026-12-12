<?php

namespace App\Http\Requests;

use App\Enums\PaidAllocationCorrectionDisposition;
use App\Enums\PaidAllocationCorrectionScope;
use App\Enums\Permission;
use App\Support\Finance\ManilaReportMonth;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CorrectPaidAllocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission(Permission::CorrectPaidAllocations) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $authorityReference = $this->input('external_authority_reference');
        $reason = $this->input('reason');
        $idempotencyKey = $this->input('idempotency_key');

        $this->merge([
            'external_authority_reference' => is_string($authorityReference) ? trim($authorityReference) : $authorityReference,
            'reason' => is_string($reason) ? trim($reason) : $reason,
            'idempotency_key' => is_string($idempotencyKey) && trim($idempotencyKey) !== '' ? trim($idempotencyKey) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'source_obligation_id' => ['required', 'integer', 'min:1'],
            'target_obligation_id' => ['required', 'integer', 'min:1'],
            'correction_disposition' => [
                'required',
                'string',
                Rule::in(PaidAllocationCorrectionDisposition::values()),
            ],
            'correction_scope' => [
                'required',
                'string',
                Rule::in(PaidAllocationCorrectionScope::values()),
            ],
            'external_authority_reference' => ['required', 'string', 'min:1', 'max:255'],
            'reason' => ['required', 'string', 'min:1', 'max:1000'],
            'effective_date_local' => ['required', 'date_format:Y-m-d'],
            'expected_allocation_version' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['nullable', 'string', 'min:1', 'max:128'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'correction_disposition.in' => 'Only explicitly permitted synthetic reallocation dispositions are allowed. Unspecified reversals, refunds, or negative adjustments are denied pending GATE-04.',
            'correction_scope.in' => 'Specify whether this correction addresses a member allocation error or a PMA remittance adjustment.',
            'external_authority_reference.required' => 'An approved external authority reference is required for every paid allocation correction.',
            'reason.required' => 'Provide a written reason documenting this paid allocation correction.',
            'effective_date_local.required' => 'Provide the effective date (Asia/Manila) for this paid allocation correction.',
            'effective_date_local.date_format' => 'Enter the effective date in YYYY-MM-DD format.',
        ];
    }

    public function sourceObligationId(): int
    {
        return (int) $this->validated('source_obligation_id');
    }

    public function targetObligationId(): int
    {
        return (int) $this->validated('target_obligation_id');
    }

    public function correctionDisposition(): PaidAllocationCorrectionDisposition
    {
        return PaidAllocationCorrectionDisposition::from((string) $this->validated('correction_disposition'));
    }

    public function correctionScope(): PaidAllocationCorrectionScope
    {
        return PaidAllocationCorrectionScope::from((string) $this->validated('correction_scope'));
    }

    public function externalAuthorityReference(): string
    {
        return (string) $this->validated('external_authority_reference');
    }

    public function reason(): string
    {
        return (string) $this->validated('reason');
    }

    public function effectiveDateLocal(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat(
            'Y-m-d',
            (string) $this->validated('effective_date_local'),
            ManilaReportMonth::TIMEZONE,
        )->startOfDay();
    }

    public function expectedAllocationVersion(): int
    {
        return (int) $this->validated('expected_allocation_version');
    }

    public function idempotencyKey(): ?string
    {
        $value = $this->validated('idempotency_key');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
