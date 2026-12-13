<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreElectionPositionRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:120'],
            'seat_count' => ['required', 'integer', 'min:1', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'authority_reference' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Enter the approved position title.',
            'seat_count.required' => 'Enter the approved number of seats for this position.',
            'seat_count.min' => 'Seat count must be at least 1.',
            'authority_reference.required' => 'Enter the authority reference approving this position.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (['title', 'authority_reference'] as $field) {
                $value = $this->input($field);

                if (is_string($value) && trim($value) === '') {
                    $validator->errors()->add($field, 'This field cannot be blank.');
                }
            }
        });
    }

    public function positionTitle(): string
    {
        return trim((string) $this->string('title'));
    }

    public function seatCount(): int
    {
        return (int) $this->integer('seat_count');
    }

    public function sortOrder(): int
    {
        $raw = $this->input('sort_order');

        if ($raw === null || $raw === '') {
            return 0;
        }

        return (int) $this->integer('sort_order');
    }

    public function authorityReference(): string
    {
        return trim((string) $this->string('authority_reference'));
    }
}
