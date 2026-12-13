<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RetireReturnedControlNumberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'retirement_reason' => ['required', 'string', 'max:1000'],
        ];
    }

    public function retirementReason(): string
    {
        return trim((string) $this->validated('retirement_reason'));
    }
}
