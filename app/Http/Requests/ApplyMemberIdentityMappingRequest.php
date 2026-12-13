<?php

namespace App\Http\Requests;

use App\Models\LegacyIdentityCandidate;
use Illuminate\Foundation\Http\FormRequest;

class ApplyMemberIdentityMappingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('applyMapping', LegacyIdentityCandidate::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
