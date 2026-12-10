<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesFeeSchedulePayload;
use App\Models\FeeSchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreFeeScheduleRequest extends FormRequest
{
    use ValidatesFeeSchedulePayload;

    public function authorize(): bool
    {
        return $this->user()?->can('create', FeeSchedule::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->prepareFeeScheduleInputs();
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return $this->feeScheduleRules();
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return $this->feeScheduleAfterValidators();
    }

    protected function existingFeeScheduleForValidation(): ?FeeSchedule
    {
        return null;
    }
}
