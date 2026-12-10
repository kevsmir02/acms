<?php

namespace Database\Factories;

use App\Models\BalanceDefinition;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BalanceDefinition> */
class BalanceDefinitionFactory extends Factory
{
    protected $model = BalanceDefinition::class;

    public function definition(): array
    {
        return [
            'title' => sprintf('Historical Balance %s', $this->faker->unique()->numerify('###')),
            'description' => $this->faker->optional()->sentence(),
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
