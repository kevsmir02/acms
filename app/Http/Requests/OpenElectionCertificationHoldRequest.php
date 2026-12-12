<?php

namespace App\Http\Requests;

use App\Enums\ElectionCertificationHoldType;
use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OpenElectionCertificationHoldRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission(Permission::CertifyElectionResults) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'hold_type' => ['required', 'string', Rule::enum(ElectionCertificationHoldType::class)],
            'election_position_id' => ['nullable', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:255'],
            'summary' => ['required', 'string', 'max:2000'],
            'authority_reference' => ['required', 'string', 'max:255'],
        ];
    }

    public function holdType(): ElectionCertificationHoldType
    {
        return ElectionCertificationHoldType::from((string) $this->validated('hold_type'));
    }

    public function positionId(): ?int
    {
        $raw = $this->validated('election_position_id');

        return is_numeric($raw) ? (int) $raw : null;
    }

    public function holdTitle(): string
    {
        return trim((string) $this->validated('title'));
    }

    public function holdSummary(): string
    {
        return trim((string) $this->validated('summary'));
    }

    public function authorityReference(): string
    {
        return trim((string) $this->validated('authority_reference'));
    }
}
