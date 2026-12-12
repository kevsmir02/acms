<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReplaceElectionCandidateRequest extends FormRequest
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
            'member_id' => ['nullable', 'integer', 'min:1'],
            'display_name' => ['nullable', 'string', 'max:180'],
            'candidate_code' => ['nullable', 'string', 'max:64'],
            'approval_source' => ['required', 'string', 'max:255'],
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
            'approval_source.required' => 'Enter the source certifying the replacement candidate.',
            'authority_reference.required' => 'Enter the authority reference authorizing this replacement.',
            'change_reason.required' => 'Explain the authorized basis for replacing this candidate.',
            'change_reason.min' => 'Provide at least 10 characters explaining the authorized basis for this replacement.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (['approval_source', 'authority_reference'] as $field) {
                $value = $this->input($field);

                if (is_string($value) && trim($value) === '') {
                    $validator->errors()->add($field, 'This field cannot be blank.');
                }
            }

            $reason = $this->input('change_reason');
            if (is_string($reason) && mb_strlen(trim($reason)) < 10) {
                $validator->errors()->add('change_reason', 'Provide at least 10 characters explaining the authorized basis for this replacement.');
            }

            if ($this->memberId() === null && $this->displayName() === null) {
                $validator->errors()->add('display_name', 'Enter the replacement candidate display name or link a member record.');
            }
        });
    }

    public function memberId(): ?int
    {
        $raw = $this->input('member_id');

        if ($raw === null || $raw === '') {
            return null;
        }

        $parsed = filter_var($raw, FILTER_VALIDATE_INT);

        return $parsed !== false && $parsed > 0 ? $parsed : null;
    }

    public function displayName(): ?string
    {
        $raw = $this->input('display_name');

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return trim($raw);
    }

    public function candidateCode(): ?string
    {
        $raw = $this->input('candidate_code');

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return trim($raw);
    }

    public function approvalSource(): string
    {
        return trim((string) $this->string('approval_source'));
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
