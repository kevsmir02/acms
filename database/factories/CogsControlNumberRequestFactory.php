<?php

namespace Database\Factories;

use App\Models\CogsControlNumberRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CogsControlNumberRequest>
 */
class CogsControlNumberRequestFactory extends Factory
{
    protected $model = CogsControlNumberRequest::class;

    public function definition(): array
    {
        $requestReference = 'COGS-REQ-'.fake()->unique()->numerify('2026-####');

        return [
            'request_reference' => $requestReference,
            'request_reference_normalized' => mb_strtolower($requestReference, 'UTF-8'),
            'external_custody_reference' => null,
            'created_by_user_id' => User::factory(),
        ];
    }
}
