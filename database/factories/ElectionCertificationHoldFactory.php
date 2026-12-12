<?php

namespace Database\Factories;

use App\Enums\ElectionCertificationHoldStatus;
use App\Enums\ElectionCertificationHoldType;
use App\Models\Election;
use App\Models\ElectionCertificationHold;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ElectionCertificationHold>
 */
class ElectionCertificationHoldFactory extends Factory
{
    protected $model = ElectionCertificationHold::class;

    public function definition(): array
    {
        return [
            'election_id' => Election::factory(),
            'election_position_id' => null,
            'hold_type' => ElectionCertificationHoldType::Protest,
            'status' => ElectionCertificationHoldStatus::Open,
            'title' => 'Synthetic Protest Docket '.fake()->unique()->numerify('###'),
            'summary' => 'Synthetic certification hold awaiting COMELEC adjudication.',
            'authority_reference' => 'SYN-COMELEC-HOLD-'.fake()->unique()->numerify('2027-####'),
            'opened_by_user_id' => User::factory(),
            'opened_at' => CarbonImmutable::now('UTC'),
            'resolved_by_user_id' => null,
            'resolved_at' => null,
            'adjudication_authority_reference' => null,
            'adjudication_disposition' => null,
        ];
    }
}
