<?php

namespace App\Http\Requests;

use App\Enums\PmaNoRemittanceReason;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Models\ReturnedControlNumber;
use App\Support\Pma\PmaStringNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreReturnedControlNumberRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return Gate::forUser($user)->allows('create', ReturnedControlNumber::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'control_number_literal' => is_string($this->input('control_number_literal'))
                ? trim($this->input('control_number_literal'))
                : $this->input('control_number_literal'),
            'return_source' => is_string($this->input('return_source'))
                ? trim($this->input('return_source'))
                : $this->input('return_source'),
            'return_source_reference' => PmaStringNormalizer::optionalString($this->input('return_source_reference')),
            'member_id' => $this->normalizeOptionalInteger($this->input('member_id')),
            'reported_member_name' => PmaStringNormalizer::optionalString($this->input('reported_member_name')),
            'reported_pma_number' => PmaStringNormalizer::optionalString($this->input('reported_pma_number')),
            'fiscal_year_id' => $this->normalizeOptionalInteger($this->input('fiscal_year_id')),
            'reported_fiscal_period' => PmaStringNormalizer::optionalString($this->input('reported_fiscal_period')),
            'external_return_date' => PmaStringNormalizer::optionalString($this->input('external_return_date')),
            'external_return_date_unknown' => filter_var(
                $this->input('external_return_date_unknown', false),
                FILTER_VALIDATE_BOOLEAN,
            ),
            'external_issuance_date' => PmaStringNormalizer::optionalString($this->input('external_issuance_date')),
            'external_issuance_date_unknown' => filter_var(
                $this->input('external_issuance_date_unknown', false),
                FILTER_VALIDATE_BOOLEAN,
            ),
            'remittance_linkage_mode' => PmaStringNormalizer::optionalString($this->input('remittance_linkage_mode')),
            'pma_remittance_filing_id' => $this->normalizeOptionalInteger($this->input('pma_remittance_filing_id')),
            'cogs_control_number_request_id' => $this->normalizeOptionalInteger($this->input('cogs_control_number_request_id')),
            'cogs_control_number_request_link_id' => $this->normalizeOptionalInteger($this->input('cogs_control_number_request_link_id')),
            'no_remittance_reason' => PmaStringNormalizer::optionalString($this->input('no_remittance_reason')),
            'no_remittance_evidence_source' => PmaStringNormalizer::optionalString($this->input('no_remittance_evidence_source')),
            'no_remittance_evidence_basis' => PmaStringNormalizer::optionalString($this->input('no_remittance_evidence_basis')),
            'no_remittance_confirmed' => filter_var(
                $this->input('no_remittance_confirmed', false),
                FILTER_VALIDATE_BOOLEAN,
            ),
            'provenance_notes' => PmaStringNormalizer::optionalString($this->input('provenance_notes')),
            'idempotency_key' => PmaStringNormalizer::optionalString($this->input('idempotency_key')),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'control_number_literal' => ['required', 'string', 'max:255'],
            'return_source' => ['required', 'string', 'max:255'],
            'return_source_reference' => ['nullable', 'string', 'max:500'],
            'member_id' => ['nullable', 'integer', 'min:1'],
            'reported_member_name' => ['nullable', 'string', 'max:255'],
            'reported_pma_number' => ['nullable', 'string', 'max:64'],
            'fiscal_year_id' => ['nullable', 'integer', 'min:1'],
            'reported_fiscal_period' => ['nullable', 'string', 'max:128'],
            'external_return_date' => ['nullable', 'string', 'max:32'],
            'external_return_date_unknown' => ['required', 'boolean'],
            'external_issuance_date' => ['nullable', 'string', 'max:32'],
            'external_issuance_date_unknown' => ['required', 'boolean'],
            'remittance_linkage_mode' => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (PmaReturnedControlLinkageMode $mode): string => $mode->value,
                    PmaReturnedControlLinkageMode::cases(),
                )),
            ],
            'pma_remittance_filing_id' => ['nullable', 'integer', 'min:1'],
            'cogs_control_number_request_id' => ['nullable', 'integer', 'min:1'],
            'cogs_control_number_request_link_id' => ['nullable', 'integer', 'min:1'],
            'no_remittance_reason' => [
                'nullable',
                'string',
                Rule::in(array_map(
                    static fn (PmaNoRemittanceReason $reason): string => $reason->value,
                    PmaNoRemittanceReason::cases(),
                )),
            ],
            'no_remittance_evidence_source' => ['nullable', 'string', 'max:255'],
            'no_remittance_evidence_basis' => ['nullable', 'string', 'max:2000'],
            'no_remittance_confirmed' => ['required', 'boolean'],
            'provenance_notes' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'control_number_literal.required' => 'Enter the returned PMA control number exactly as supplied.',
            'return_source.required' => 'Identify the PMA return source (for example, the acknowledgment email or transmittal batch).',
            'remittance_linkage_mode.required' => 'Select how this return connects to PMA remittance evidence.',
        ];
    }

    public function controlNumberLiteral(): string
    {
        return (string) $this->validated('control_number_literal');
    }

    public function returnSource(): string
    {
        return (string) $this->validated('return_source');
    }

    public function returnSourceReference(): ?string
    {
        return $this->validatedOptionalString('return_source_reference');
    }

    public function memberId(): ?int
    {
        return $this->validatedOptionalInt('member_id');
    }

    public function reportedMemberName(): ?string
    {
        return $this->validatedOptionalString('reported_member_name');
    }

    public function reportedPmaNumber(): ?string
    {
        return $this->validatedOptionalString('reported_pma_number');
    }

    public function fiscalYearId(): ?int
    {
        return $this->validatedOptionalInt('fiscal_year_id');
    }

    public function reportedFiscalPeriod(): ?string
    {
        return $this->validatedOptionalString('reported_fiscal_period');
    }

    public function externalReturnDate(): ?string
    {
        return $this->validatedOptionalString('external_return_date');
    }

    public function externalReturnDateUnknown(): bool
    {
        return (bool) $this->validated('external_return_date_unknown');
    }

    public function externalIssuanceDate(): ?string
    {
        return $this->validatedOptionalString('external_issuance_date');
    }

    public function externalIssuanceDateUnknown(): bool
    {
        return (bool) $this->validated('external_issuance_date_unknown');
    }

    public function remittanceLinkageMode(): PmaReturnedControlLinkageMode
    {
        return PmaReturnedControlLinkageMode::from((string) $this->validated('remittance_linkage_mode'));
    }

    public function pmaRemittanceFilingId(): ?int
    {
        return $this->validatedOptionalInt('pma_remittance_filing_id');
    }

    public function cogsControlNumberRequestId(): ?int
    {
        return $this->validatedOptionalInt('cogs_control_number_request_id');
    }

    public function cogsControlNumberRequestLinkId(): ?int
    {
        return $this->validatedOptionalInt('cogs_control_number_request_link_id');
    }

    public function noRemittanceReason(): ?PmaNoRemittanceReason
    {
        $raw = $this->validatedOptionalString('no_remittance_reason');

        return $raw !== null ? PmaNoRemittanceReason::from($raw) : null;
    }

    public function noRemittanceEvidenceSource(): ?string
    {
        return $this->validatedOptionalString('no_remittance_evidence_source');
    }

    public function noRemittanceEvidenceBasis(): ?string
    {
        return $this->validatedOptionalString('no_remittance_evidence_basis');
    }

    public function noRemittanceConfirmed(): bool
    {
        return (bool) $this->validated('no_remittance_confirmed');
    }

    public function provenanceNotes(): ?string
    {
        return $this->validatedOptionalString('provenance_notes');
    }

    public function idempotencyKey(): ?string
    {
        return $this->validatedOptionalString('idempotency_key');
    }

    private function normalizeOptionalInteger(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            return $trimmed === '' ? null : $trimmed;
        }

        return $value;
    }

    private function validatedOptionalString(string $key): ?string
    {
        $value = $this->validated($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function validatedOptionalInt(string $key): ?int
    {
        $value = $this->validated($key);

        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }
}
