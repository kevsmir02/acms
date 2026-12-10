<?php

namespace App\Http\Requests;

use App\Enums\OutstandingReportStatusFilter;
use Illuminate\Validation\Rule;

class MonthlyOutstandingReportRequest extends MonthlyFinancialReportRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['nullable', 'string', Rule::enum(OutstandingReportStatusFilter::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'status.Illuminate\Validation\Rules\Enum' => 'Select a valid settlement status filter.',
        ];
    }

    public function statusFilter(): OutstandingReportStatusFilter
    {
        $status = $this->validated('status');

        if (is_string($status) && trim($status) !== '') {
            return OutstandingReportStatusFilter::from(trim($status));
        }

        return OutstandingReportStatusFilter::AllUnsettled;
    }
}
