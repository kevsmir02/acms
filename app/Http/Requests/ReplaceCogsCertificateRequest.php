<?php

namespace App\Http\Requests;

use App\Enums\CogsCertificateDispositionReasonCategory;
use App\Enums\CogsCertificateDispositionType;
use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReplaceCogsCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (
            $user === null
            || ! $user->hasPermission(Permission::RecordCogsCertificateDispositions)
            || ! $user->hasPermission(Permission::IssueCogsCertificates)
        ) {
            return false;
        }

        if ($this->boolean('authorize_release') && ! $user->hasPermission(Permission::ReleaseCogsCertificates)) {
            return false;
        }

        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'returned_control_number_id' => ['required', 'integer', 'exists:returned_control_numbers,id'],
            'reason_category' => [
                'required',
                'string',
                Rule::in(CogsCertificateDispositionReasonCategory::valuesForType(CogsCertificateDispositionType::Replaced)),
            ],
            'disposition_reason' => ['required', 'string', 'max:1000'],
            'authority_reference' => ['required', 'string', 'max:255'],
            'evidence_summary' => ['required', 'string', 'max:1000'],
            'certificate_date' => ['nullable', 'date_format:Y-m-d'],
            'authorize_release' => ['sometimes', 'boolean'],
            'release_reason' => ['required_if:authorize_release,true,1', 'nullable', 'string', 'max:500'],
            'release_authority_reference' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'returned_control_number_id.required' => 'Select a distinct staged returned PMA control number for the replacement certificate.',
            'returned_control_number_id.exists' => 'The selected returned control number could not be found.',
            'reason_category.required' => 'Select a replacement correction category.',
            'reason_category.in' => 'Select a valid replacement correction category.',
            'disposition_reason.required' => 'Provide a clear reason documenting why this replacement certificate is required.',
            'authority_reference.required' => 'Provide an issuer authority reference authorizing this replacement disposition.',
            'evidence_summary.required' => 'Document the verified supporting evidence relied upon for this replacement.',
            'certificate_date.date_format' => 'Provide a valid certificate date in YYYY-MM-DD format.',
            'release_reason.required_if' => 'Provide an explicit release authorization reason when releasing alongside replacement.',
        ];
    }

    public function returnedControlNumberId(): int
    {
        return (int) $this->validated('returned_control_number_id');
    }

    public function reasonCategory(): CogsCertificateDispositionReasonCategory
    {
        return CogsCertificateDispositionReasonCategory::from((string) $this->validated('reason_category'));
    }

    public function dispositionReason(): string
    {
        return (string) $this->validated('disposition_reason');
    }

    public function authorityReference(): string
    {
        return (string) $this->validated('authority_reference');
    }

    public function evidenceSummary(): string
    {
        return (string) $this->validated('evidence_summary');
    }

    public function certificateDate(): ?string
    {
        $value = $this->validated('certificate_date');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function authorizeRelease(): bool
    {
        return $this->boolean('authorize_release');
    }

    public function releaseReason(): ?string
    {
        $value = $this->validated('release_reason');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function releaseAuthorityReference(): ?string
    {
        $value = $this->validated('release_authority_reference');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function idempotencyKey(): ?string
    {
        $value = $this->validated('idempotency_key');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
