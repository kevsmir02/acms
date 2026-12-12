<?php

namespace App\Http\Requests;

use App\Enums\PrcLicenceVerificationStatus;
use App\Models\PrcLicenceVerification;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StorePrcLicenceVerificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return Gate::forUser($user)->allows('create', PrcLicenceVerification::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'verification_status' => $this->trimString($this->input('verification_status')),
            'verified_expiry_date' => $this->trimNullableString($this->input('verified_expiry_date')),
            'verified_prc_number' => $this->trimNullableString($this->input('verified_prc_number')),
            'evidence_source' => $this->trimString($this->input('evidence_source')),
            'external_evidence_reference' => $this->trimString($this->input('external_evidence_reference')),
            'verification_notes' => $this->trimNullableString($this->input('verification_notes')),
            'idempotency_key' => $this->trimNullableString($this->input('idempotency_key')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'verification_status' => [
                'required',
                'string',
                Rule::in(PrcLicenceVerificationStatus::values()),
            ],
            'verified_expiry_date' => [
                'nullable',
                'required_if:verification_status,'.PrcLicenceVerificationStatus::Verified->value,
                'date_format:Y-m-d',
            ],
            'verified_prc_number' => ['nullable', 'string', 'max:64'],
            'evidence_source' => ['required', 'string', 'max:255'],
            'external_evidence_reference' => ['required', 'string', 'max:500'],
            'verification_notes' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
            'fiscal_year_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'verification_status.required' => 'Select a PRC verification decision.',
            'verified_expiry_date.required_if' => 'Enter the verified PRC licence expiry date when recording a verified decision.',
            'verified_expiry_date.date_format' => 'Enter a valid expiry date in YYYY-MM-DD format.',
            'evidence_source.required' => 'Enter the external PRC verification source.',
            'external_evidence_reference.required' => 'Enter the external PRC evidence reference.',
        ];
    }

    public function verificationStatus(): PrcLicenceVerificationStatus
    {
        return PrcLicenceVerificationStatus::from((string) $this->validated('verification_status'));
    }

    public function verifiedExpiryDate(): ?string
    {
        $value = $this->validated('verified_expiry_date');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function verifiedPrcNumber(): ?string
    {
        $value = $this->validated('verified_prc_number');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function evidenceSource(): string
    {
        return (string) $this->validated('evidence_source');
    }

    public function externalEvidenceReference(): string
    {
        return (string) $this->validated('external_evidence_reference');
    }

    public function verificationNotes(): ?string
    {
        $value = $this->validated('verification_notes');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function idempotencyKey(): ?string
    {
        $value = $this->validated('idempotency_key');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function fiscalYearId(): ?int
    {
        $value = $this->validated('fiscal_year_id');

        return is_numeric($value) ? (int) $value : null;
    }

    private function trimString(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private function trimNullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
