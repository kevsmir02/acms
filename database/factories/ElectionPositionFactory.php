<?php

namespace Database\Factories;

use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ElectionPosition>
 */
class ElectionPositionFactory extends Factory
{
    protected $model = ElectionPosition::class;

    public function definition(): array
    {
        $sequence = $this->faker->unique()->numberBetween(1000, 999999);

        return [
            'election_id' => Election::factory(),
            'title' => sprintf('Synthetic Position %d', $sequence),
            'seat_count' => 1,
            'sort_order' => 0,
            'authority_reference' => sprintf('SYN-POS-AUTH-%d', $sequence),
            'is_active' => true,
            'deactivated_at' => null,
            'created_by_user_id' => User::factory(),
            'updated_by_user_id' => static fn (array $attributes) => $attributes['created_by_user_id'],
        ];
    }
}
