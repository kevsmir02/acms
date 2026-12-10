<?php

namespace Database\Factories;

use App\Models\LegacyIdentityCandidate;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LegacyIdentityCandidate> */
class LegacyIdentityCandidateFactory extends Factory
{
    protected $model = LegacyIdentityCandidate::class;

    public function definition(): array
    {
        return [
            'legacy_source_dataset' => 'synthetic-legacy-2026-12',
            'legacy_source_collection' => 'legacy_members',
            'legacy_source_record_ref' => 'cand-'.fake()->unique()->numerify('####'),
            'first_name' => fake()->firstName(),
            'middle_name' => fake()->optional()->firstName(),
            'last_name' => fake()->lastName(),
            'pma_number' => 'PMA-'.fake()->numerify('######'),
            'prc_number' => fake()->numerify('00#####'),
            'recorded_classification' => 'Life Member',
            'resolved_member_id' => null,
        ];
    }
}
