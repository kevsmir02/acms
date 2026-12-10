<?php

namespace Database\Factories;

use App\Models\FiscalYear;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FiscalYear> */
class FiscalYearFactory extends Factory
{
    private static int $nextYear = 2030;

    protected $model = FiscalYear::class;

    public function definition(): array
    {
        $startYear = self::$nextYear++;
        $endYear = $startYear + 1;

        return [
            'label' => sprintf('FY %d-%d', $startYear, $endYear),
            'starts_on' => sprintf('%d-06-01', $startYear),
            'ends_on' => sprintf('%d-05-31', $endYear),
        ];
    }

    public function forStartYear(int $startYear): static
    {
        $endYear = $startYear + 1;

        return $this->state(fn (): array => [
            'label' => sprintf('FY %d-%d', $startYear, $endYear),
            'starts_on' => sprintf('%d-06-01', $startYear),
            'ends_on' => sprintf('%d-05-31', $endYear),
        ]);
    }
}
