<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateElectionInterimCountsAuthorizationRequest extends FormRequest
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
            'interim_counts_authorized' => ['required', 'boolean'],
            'authority_reference' => ['required', 'string', 'max:255'],
            'change_reason' => ['required', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (['authority_reference', 'change_reason'] as $field) {
                $value = $this->input($field);

                if (is_string($value) && trim($value) === '') {
                    $validator->errors()->add($field, 'This field cannot be blank.');
                }
            }
        });
    }

    public function isAuthorized(): bool
    {
        return $this->boolean('interim_counts_authorized');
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
