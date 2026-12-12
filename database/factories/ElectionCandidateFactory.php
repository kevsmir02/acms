<?php

namespace Database\Factories;

use App\Enums\ElectionCandidateStatus;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ElectionCandidate>
 */
class ElectionCandidateFactory extends Factory
{
    protected $model = ElectionCandidate::class;

    public function definition(): array
    {
        $sequence = $this->faker->unique()->numberBetween(1000, 999999);

        return [
            'election_id' => Election::factory(),
            'election_position_id' => static fn (array $attributes) => ElectionPosition::factory()->create([
                'election_id' => $attributes['election_id'],
            ])->id,
            'member_id' => null,
            'display_name' => sprintf('Dr. Synthetic Candidate %d', $sequence),
            'candidate_code' => null,
            'status' => ElectionCandidateStatus::Active,
            'replaced_by_candidate_id' => null,
            'sort_order' => 0,
            'approval_source' => 'Synthetic Election Committee Slate',
            'approval_reference' => sprintf('SYN-SLATE-2027-%d', $sequence),
            'status_changed_at' => null,
            'status_change_reason' => null,
            'status_change_authority_reference' => null,
            'created_by_user_id' => User::factory(),
            'updated_by_user_id' => static fn (array $attributes) => $attributes['created_by_user_id'],
        ];
    }
}
