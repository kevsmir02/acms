<?php

namespace Database\Factories;

use App\Enums\ElectionVoterContactChannelStatus;
use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Models\Election;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollVersion;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ElectionVoterRollEntry>
 */
class ElectionVoterRollEntryFactory extends Factory
{
    protected $model = ElectionVoterRollEntry::class;

    public function definition(): array
    {
        return [
            'election_id' => Election::factory(),
            'election_voter_roll_version_id' => ElectionVoterRollVersion::factory(),
            'member_id' => Member::factory(),
            'legacy_identity_candidate_id' => null,
            'entry_status' => ElectionVoterRollEntryStatus::Admitted,
            'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList,
            'grants_roll_eligibility' => true,
            'source_reference' => 'SYN-ROLL-ROW-'.$this->faker->unique()->numerify('####'),
            'authority_reference' => 'SYN-LCOM-ROLL-2027-01',
            'unresolved_identity_label' => null,
            'unresolved_identifier_reference' => null,
            'contact_channel_status' => ElectionVoterContactChannelStatus::NotAssessed,
            'exception_evidence' => null,
            'exception_authority_reference' => null,
            'change_reason' => null,
            'previous_entry_id' => null,
            'recorded_by_user_id' => User::factory(),
            'updated_by_user_id' => User::factory(),
        ];
    }
}
