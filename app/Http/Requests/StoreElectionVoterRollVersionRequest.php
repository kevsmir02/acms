<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

class StoreElectionVoterRollVersionRequest extends FormRequest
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
            'list_source' => ['required', 'string', 'max:255'],
            'authority_reference' => ['required', 'string', 'max:255'],
            'change_summary' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'list_source' => is_string($this->input('list_source')) ? trim($this->input('list_source')) : '',
            'authority_reference' => is_string($this->input('authority_reference')) ? trim($this->input('authority_reference')) : '',
            'change_summary' => is_string($this->input('change_summary')) && trim($this->input('change_summary')) !== ''
                ? trim($this->input('change_summary'))
                : null,
        ]);
    }

    public function listSource(): string
    {
        return (string) $this->validated('list_source');
    }

    public function authorityReference(): string
    {
        return (string) $this->validated('authority_reference');
    }

    public function changeSummary(): ?string
    {
        $summary = $this->validated('change_summary');

        return is_string($summary) && trim($summary) !== '' ? trim($summary) : null;
    }
}
