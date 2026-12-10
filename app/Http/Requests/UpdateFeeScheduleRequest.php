<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesFeeSchedulePayload;
use App\Models\FeeSchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateFeeScheduleRequest extends FormRequest
{
    use ValidatesFeeSchedulePayload;

    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', FeeSchedule::class) ?? false;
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
        $routeParam = $this->route('feeSchedule');

        if (! is_numeric($routeParam)) {
            return null;
        }

        return FeeSchedule::query()->find((int) $routeParam);
    }
}
