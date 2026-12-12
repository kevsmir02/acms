<?php

namespace App\Http\Requests;

use App\Enums\CogsCertificateDispositionReasonCategory;
use App\Enums\CogsCertificateDispositionType;
use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WithdrawCogsCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->hasPermission(Permission::RecordCogsCertificateDispositions);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'reason_category' => [
                'required',
                'string',
                Rule::in(CogsCertificateDispositionReasonCategory::valuesForType(CogsCertificateDispositionType::Withdrawn)),
            ],
            'disposition_reason' => ['required', 'string', 'max:1000'],
            'authority_reference' => ['required', 'string', 'max:255'],
            'evidence_summary' => ['required', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason_category.required' => 'Select a withdrawal reason category.',
            'reason_category.in' => 'Select a valid withdrawal reason category.',
            'disposition_reason.required' => 'Provide a clear reason documenting why this certificate is being withdrawn.',
            'authority_reference.required' => 'Provide an issuer authority reference authorizing this withdrawal.',
            'evidence_summary.required' => 'Document the verified supporting evidence relied upon for this withdrawal.',
        ];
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

    public function idempotencyKey(): ?string
    {
        $value = $this->validated('idempotency_key');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
