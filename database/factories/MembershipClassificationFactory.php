<?php

namespace Database\Factories;

use App\Models\MembershipClassification;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MembershipClassification> */
class MembershipClassificationFactory extends Factory
{
    protected $model = MembershipClassification::class;

    public function definition(): array
    {
        return [
            'name' => 'Classification '.fake()->unique()->numerify('####'),
            'description' => fake()->optional()->sentence(),
            'is_active' => true,
            'is_default' => false,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }

    public function default(): static
    {
        return $this->state(fn (): array => [
            'is_active' => true,
            'is_default' => true,
        ]);
    }
}
