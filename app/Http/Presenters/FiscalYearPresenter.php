<?php

namespace App\Http\Presenters;

use App\Models\FiscalYear;

class FiscalYearPresenter
{
    /**
     * @return array{
     *     id: string,
     *     label: string,
     *     startsOn: string,
     *     endsOn: string,
     *     feeScheduleCount: int,
     * }
     */
    public static function row(FiscalYear $fiscalYear): array
    {
        $scheduleCount = $fiscalYear->getAttribute('fee_schedules_count');

        return [
            'id' => (string) $fiscalYear->id,
            'label' => $fiscalYear->label,
            'startsOn' => $fiscalYear->starts_on->format('Y-m-d'),
            'endsOn' => $fiscalYear->ends_on->format('Y-m-d'),
            'feeScheduleCount' => is_numeric($scheduleCount) ? (int) $scheduleCount : 0,
        ];
    }

    /**
     * @return array{
     *     id: string,
     *     label: string,
     *     startsOn: string,
     *     endsOn: string,
     * }
     */
    public static function option(FiscalYear $fiscalYear): array
    {
        return [
            'id' => (string) $fiscalYear->id,
            'label' => $fiscalYear->label,
            'startsOn' => $fiscalYear->starts_on->format('Y-m-d'),
            'endsOn' => $fiscalYear->ends_on->format('Y-m-d'),
        ];
    }
}
