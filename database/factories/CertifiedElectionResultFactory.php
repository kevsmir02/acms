<?php

namespace Database\Factories;

use App\Models\CertifiedElectionResult;
use App\Models\Election;
use App\Models\ElectionVoterRollVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CertifiedElectionResult>
 */
class CertifiedElectionResultFactory extends Factory
{
    protected $model = CertifiedElectionResult::class;

    public function definition(): array
    {
        $now = CarbonImmutable::now('UTC');

        return [
            'election_id' => Election::factory(),
            'version_number' => 1,
            'is_current' => true,
            'supersedes_result_id' => null,
            'superseded_by_result_id' => null,
            'superseded_at' => null,
            'authoritative_roll_version_id' => ElectionVoterRollVersion::factory(),
            'turnout_basis_snapshot' => [
                'accepted_ballots_count' => 1,
                'admitted_denominator_count' => 2,
                'turnout_percent' => 50.0,
                'turnout_percent_display' => '50.00%',
            ],
            'frozen_totals_snapshot' => [
                'positions' => [],
            ],
            'adjudication_snapshot' => [
                'resolved_holds' => [],
                'detected_ties' => [],
            ],
            'snapshot_sha256' => hash('sha256', fake()->unique()->uuid()),
            'authority_reference' => 'SYN-COMELEC-CERT-'.fake()->unique()->numerify('2027-####'),
            'certification_notes' => 'Synthetic certification record.',
            'supersession_authority_reference' => null,
            'supersession_reason' => null,
            'certified_by_user_id' => User::factory(),
            'certified_at' => $now,
            'certification_date_local' => $now->setTimezone('Asia/Manila')->toDateString(),
            'idempotency_key' => null,
            'created_at' => $now,
        ];
    }
}
