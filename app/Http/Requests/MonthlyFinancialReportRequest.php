<?php

namespace App\Http\Requests;

use App\Support\Finance\ManilaReportMonth;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class MonthlyFinancialReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return Gate::forUser($user)->allows('viewFinancialReports');
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'month' => ['nullable', 'string', 'regex:'.ManilaReportMonth::YEAR_MONTH_REGEX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'month.regex' => 'Select a valid reporting month in YYYY-MM format.',
        ];
    }

    public function reportMonth(): ManilaReportMonth
    {
        $month = $this->validated('month');

        if (is_string($month) && trim($month) !== '') {
            return ManilaReportMonth::fromYearMonth($month);
        }

        return ManilaReportMonth::current();
    }
}
