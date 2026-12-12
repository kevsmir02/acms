<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

class SupersedeCertifiedElectionResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission(Permission::CertifyElectionResults) ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'authority_reference' => ['required', 'string', 'max:255'],
            'supersession_authority_reference' => ['required', 'string', 'max:255'],
            'supersession_reason' => ['required', 'string', 'max:2000'],
            'certification_notes' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ];
    }

    public function authorityReference(): string
    {
        return trim((string) $this->validated('authority_reference'));
    }

    public function supersessionAuthorityReference(): string
    {
        return trim((string) $this->validated('supersession_authority_reference'));
    }

    public function supersessionReason(): string
    {
        return trim((string) $this->validated('supersession_reason'));
    }

    public function certificationNotes(): ?string
    {
        $raw = $this->validated('certification_notes');
        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);

        return $trimmed === '' ? null : $trimmed;
    }

    public function idempotencyKey(): ?string
    {
        $raw = $this->validated('idempotency_key');
        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);

        return $trimmed === '' ? null : $trimmed;
    }
}
