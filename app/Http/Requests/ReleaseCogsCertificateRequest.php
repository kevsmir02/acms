<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

class ReleaseCogsCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->hasPermission(Permission::ReleaseCogsCertificates);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'release_reason' => ['required', 'string', 'max:500'],
            'release_authority_reference' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'release_reason.required' => 'Provide an explicit release authorization reason.',
        ];
    }

    public function releaseReason(): string
    {
        return trim((string) $this->validated('release_reason'));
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
