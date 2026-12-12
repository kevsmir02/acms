<?php

namespace App\Http\Requests;

use Illuminate\Validation\Validator;

class UpdateElectionPositionRequest extends StoreElectionPositionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'change_reason' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'change_reason.required' => 'Explain the authorized reason for updating this position.',
            'change_reason.min' => 'Provide at least 10 characters explaining the authorized basis for this update.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        parent::withValidator($validator);

        $validator->after(function (Validator $validator): void {
            $reason = $this->input('change_reason');

            if (is_string($reason) && mb_strlen(trim($reason)) < 10) {
                $validator->errors()->add('change_reason', 'Provide at least 10 characters explaining the authorized basis for this update.');
            }
        });
    }

    public function changeReason(): string
    {
        return trim((string) $this->string('change_reason'));
    }
}
