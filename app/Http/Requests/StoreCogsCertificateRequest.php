<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use App\Models\CogsCertificate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreCogsCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || ! Gate::forUser($user)->allows('issue', CogsCertificate::class)) {
            return false;
        }

        if ($this->boolean('authorize_release') && ! $user->hasPermission(Permission::ReleaseCogsCertificates)) {
            return false;
        }

        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'returned_control_number_id' => ['required', 'integer', 'min:1'],
            'certificate_date' => ['nullable', 'date_format:Y-m-d'],
            'authorize_release' => ['nullable', 'boolean'],
            'release_reason' => ['nullable', 'string', 'max:500'],
            'release_authority_reference' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'returned_control_number_id.required' => 'Select a staged returned PMA control number to assign and issue.',
            'returned_control_number_id.integer' => 'Select a valid staged returned PMA control number.',
            'certificate_date.date_format' => 'Provide a valid certificate date in YYYY-MM-DD format.',
        ];
    }

    public function returnedControlNumberId(): int
    {
        return (int) $this->validated('returned_control_number_id');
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
