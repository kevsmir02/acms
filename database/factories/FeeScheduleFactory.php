<?php

namespace Database\Factories;

use App\Enums\FeeScheduleKind;
use App\Models\FeeSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FeeSchedule> */
class FeeScheduleFactory extends Factory
{
    protected $model = FeeSchedule::class;

    public function definition(): array
    {
        return [
            'name' => sprintf('Fee Schedule %s', $this->faker->unique()->numerify('###')),
            'description' => $this->faker->optional()->sentence(),
            'kind' => FeeScheduleKind::AnnualDues,
            'fiscal_year_id' => null,
            'membership_classification_id' => null,
            'target_designation' => null,
            'nominal_total' => '2900.00',
            'exemption_metadata' => null,
            'effective_from' => null,
            'effective_until' => null,
            'evidence_reference' => null,
            'is_active' => true,
            'deactivated_at' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
            'deactivated_at' => now()->utc(),
        ]);
    }
}
