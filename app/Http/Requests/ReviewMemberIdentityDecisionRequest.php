<?php

namespace App\Http\Requests;

use App\Models\LegacyIdentityCandidate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewMemberIdentityDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('reviewChangedDecision', LegacyIdentityCandidate::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $notes = $this->input('review_notes');
        $authority = $this->input('review_authority_reference');

        $this->merge([
            'review_notes' => is_string($notes) ? trim($notes) : '',
            'review_authority_reference' => is_string($authority) && trim($authority) !== '' ? trim($authority) : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'review_outcome' => ['required', 'string', Rule::in(['approve', 'reject'])],
            'review_notes' => ['required', 'string', 'max:2000'],
            'review_authority_reference' => ['nullable', 'string', 'max:128'],
        ];
    }

    public function approves(): bool
    {
        return $this->validated('review_outcome') === 'approve';
    }

    public function reviewNotes(): string
    {
        return (string) $this->validated('review_notes');
    }

    public function reviewAuthorityReference(): ?string
    {
        $value = $this->validated('review_authority_reference');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
