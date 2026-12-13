<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class WithdrawElectionCandidateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->hasPermission(Permission::ManageElectionSetup);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'authority_reference' => ['required', 'string', 'max:255'],
            'change_reason' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'authority_reference.required' => 'Enter the authority reference authorizing this withdrawal.',
            'change_reason.required' => 'Explain the authorized reason for withdrawing this candidate.',
            'change_reason.min' => 'Provide at least 10 characters explaining the authorized basis for this withdrawal.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $ref = $this->input('authority_reference');
            if (is_string($ref) && trim($ref) === '') {
                $validator->errors()->add('authority_reference', 'Enter the authority reference authorizing this withdrawal.');
            }

            $reason = $this->input('change_reason');
            if (is_string($reason) && mb_strlen(trim($reason)) < 10) {
                $validator->errors()->add('change_reason', 'Provide at least 10 characters explaining the authorized basis for this withdrawal.');
            }
        });
    }

    public function authorityReference(): string
    {
        return trim((string) $this->string('authority_reference'));
    }

    public function changeReason(): string
    {
        return trim((string) $this->string('change_reason'));
    }
}
