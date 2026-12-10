<?php

namespace App\Http\Requests;

use App\Models\Obligation;
use Illuminate\Foundation\Http\FormRequest;

class DismissObligationReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Obligation::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $approvalRef = $this->input('external_approval_reference');

        $this->merge([
            'reason' => is_string($this->input('reason')) ? trim($this->input('reason')) : $this->input('reason'),
            'external_approval_reference' => is_string($approvalRef) && trim($approvalRef) !== ''
                ? trim($approvalRef)
                : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:1000'],
            'external_approval_reference' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function reason(): string
    {
        /** @var string $reason */
        $reason = $this->validated('reason');

        return $reason;
    }

    public function externalApprovalReference(): ?string
    {
        $ref = $this->validated('external_approval_reference');

        return is_string($ref) && $ref !== '' ? $ref : null;
    }
}
