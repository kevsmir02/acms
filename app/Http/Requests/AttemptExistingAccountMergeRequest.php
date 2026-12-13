<?php

namespace App\Http\Requests;

use App\Models\LegacyIdentityCandidate;
use Illuminate\Foundation\Http\FormRequest;

class AttemptExistingAccountMergeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('attemptExistingAccountMerge', LegacyIdentityCandidate::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'primary_member_id' => ['required', 'integer', 'min:1'],
            'secondary_member_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function primaryMemberId(): int
    {
        return (int) $this->validated('primary_member_id');
    }

    public function secondaryMemberId(): int
    {
        return (int) $this->validated('secondary_member_id');
    }
}
