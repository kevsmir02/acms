<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

class RemoveElectionVoterRollEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission(Permission::ManageElectionVoterRoll) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'authority_reference' => ['required', 'string', 'max:255'],
            'change_reason' => ['required', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'authority_reference' => is_string($this->input('authority_reference')) ? trim($this->input('authority_reference')) : '',
            'change_reason' => is_string($this->input('change_reason')) ? trim($this->input('change_reason')) : '',
        ]);
    }

    public function authorityReference(): string
    {
        return (string) $this->validated('authority_reference');
    }

    public function changeReason(): string
    {
        return (string) $this->validated('change_reason');
    }
}
