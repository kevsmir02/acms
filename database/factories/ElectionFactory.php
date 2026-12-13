<?php

namespace Database\Factories;

use App\Enums\ElectionPreparationStatus;
use App\Enums\ElectionVotingStatus;
use App\Models\Election;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Election>
 */
class ElectionFactory extends Factory
{
    protected $model = Election::class;

    public function definition(): array
    {
        $opensAt = CarbonImmutable::parse('2027-03-14 08:00:00', 'Asia/Manila')->utc();
        $closesAt = CarbonImmutable::parse('2027-03-14 17:00:00', 'Asia/Manila')->utc();
        $sequence = $this->faker->unique()->numberBetween(1000, 999999);

        return [
            'election_code' => sprintf('SYN-ELEC-2027-%d', $sequence),
            'title' => sprintf('Synthetic Election %d', $sequence),
            'scope_label' => null,
            'authority_source' => 'Synthetic Election Authority Notice',
            'authority_reference' => sprintf('SYN-COMELEC-2027-%d', $sequence),
            'setup_notes' => null,
            'voting_opens_at' => $opensAt,
            'voting_closes_at' => $closesAt,
            'preparation_status' => ElectionPreparationStatus::Draft,
            'voting_status' => ElectionVotingStatus::Disabled,
            'is_synthetic_rehearsal' => false,
            'ballot_max_selections' => 15,
            'ballot_min_selections' => 1,
            'interim_counts_authorized' => false,
            'interim_counts_authority_reference' => null,
            'prepared_at' => null,
            'prepared_by_user_id' => null,
            'created_by_user_id' => User::factory(),
            'updated_by_user_id' => static fn (array $attributes) => $attributes['created_by_user_id'],
        ];
    }
}
