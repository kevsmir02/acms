<?php

namespace Database\Factories;

use App\Enums\ElectionVoterRollVersionStatus;
use App\Models\Election;
use App\Models\ElectionVoterRollVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ElectionVoterRollVersion>
 */
class ElectionVoterRollVersionFactory extends Factory
{
    protected $model = ElectionVoterRollVersion::class;

    public function definition(): array
    {
        return [
            'election_id' => Election::factory(),
            'version_number' => 1,
            'status' => ElectionVoterRollVersionStatus::Draft,
            'is_current' => false,
            'parent_version_id' => null,
            'list_source' => 'Synthetic Local COMELEC Certified Voter Roll v1',
            'authority_reference' => 'SYN-LCOM-ROLL-2027-01',
            'change_summary' => null,
            'effective_changes_snapshot' => null,
            'frozen_at' => null,
            'frozen_by_user_id' => null,
            'created_by_user_id' => User::factory(),
            'updated_by_user_id' => User::factory(),
        ];
    }
}
