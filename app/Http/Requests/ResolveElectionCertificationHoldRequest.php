<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

class ResolveElectionCertificationHoldRequest extends FormRequest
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
            'adjudication_authority_reference' => ['required', 'string', 'max:255'],
            'adjudication_disposition' => ['required', 'string', 'max:2000'],
        ];
    }

    public function adjudicationAuthorityReference(): string
    {
        return trim((string) $this->validated('adjudication_authority_reference'));
    }

    public function adjudicationDisposition(): string
    {
        return trim((string) $this->validated('adjudication_disposition'));
    }
}
