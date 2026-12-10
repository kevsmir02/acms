<?php

namespace App\Http\Requests;

use App\Models\FiscalYear;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreFiscalYearRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', FiscalYear::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $label = $this->input('label');
        $startsOn = $this->input('starts_on');
        $endsOn = $this->input('ends_on');

        $this->merge([
            'label' => is_string($label) ? trim($label) : $label,
            'starts_on' => is_string($startsOn) ? trim($startsOn) : $startsOn,
            'ends_on' => is_string($endsOn) ? trim($endsOn) : $endsOn,
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:64'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $label = $this->input('label');

                if (is_string($label) && $label !== '') {
                    $duplicateLabel = FiscalYear::query()
                        ->whereRaw('LOWER(BTRIM(label)) = LOWER(BTRIM(?))', [$label])
                        ->exists();

                    if ($duplicateLabel) {
                        $validator->errors()->add('label', 'A fiscal year with this label already exists.');
                    }
                }

                $startsOnRaw = $this->input('starts_on');
                $endsOnRaw = $this->input('ends_on');

                if (! is_string($startsOnRaw) || ! is_string($endsOnRaw)) {
                    return;
                }

                if ($validator->errors()->has('starts_on') || $validator->errors()->has('ends_on')) {
                    return;
                }

                $startsOn = CarbonImmutable::createFromFormat('!Y-m-d', $startsOnRaw);
                $endsOn = CarbonImmutable::createFromFormat('!Y-m-d', $endsOnRaw);

                if ($startsOn === null || $endsOn === null) {
                    return;
                }

                if ($startsOn->month !== 6 || $startsOn->day !== 1) {
                    $validator->errors()->add('starts_on', 'A fiscal year must start on June 1 (YYYY-06-01).');
                }

                $expectedEnd = $startsOn->year + 1;

                if ($endsOn->month !== 5 || $endsOn->day !== 31 || $endsOn->year !== $expectedEnd) {
                    $validator->errors()->add('ends_on', 'A fiscal year must end on May 31 of the following calendar year.');
                }

                if (! $validator->errors()->has('starts_on') && ! $validator->errors()->has('ends_on')) {
                    $duplicatePeriod = FiscalYear::query()
                        ->whereDate('starts_on', $startsOn->format('Y-m-d'))
                        ->orWhereDate('ends_on', $endsOn->format('Y-m-d'))
                        ->exists();

                    if ($duplicatePeriod) {
                        $validator->errors()->add('starts_on', 'A fiscal year covering this June 1 to May 31 period already exists.');
                    }
                }
            },
        ];
    }

    /** @return array{label: string, starts_on: string, ends_on: string} */
    public function fiscalYearAttributes(): array
    {
        /** @var array{label: string, starts_on: string, ends_on: string} $validated */
        $validated = $this->validated();

        return $validated;
    }
}
