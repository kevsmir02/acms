<?php

namespace Database\Factories;

use App\Enums\LegacyElectionCustodyStatus;
use App\Enums\LegacyElectionRosterDisposition;
use App\Models\LegacyElectionArchive;
use App\Models\LegacyImportBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LegacyElectionArchive>
 */
class LegacyElectionArchiveFactory extends Factory
{
    protected $model = LegacyElectionArchive::class;

    public function definition(): array
    {
        $year = fake()->numberBetween(2019, 2025);
        $suffix = fake()->unique()->numerify('###');

        return [
            'batch_id' => LegacyImportBatch::factory(),
            'last_conversion_run_id' => null,
            'stable_election_key' => sprintf('acms-election-%d-%s', $year, $suffix),
            'source_dataset_id' => 'synthetic-legacy-rehearsal-v1',
            'source_version' => 'election-archives-v1',
            'source_election_ref' => sprintf('legacy-elec-%d-%s', $year, $suffix),
            'manifest_sha256' => hash('sha256', 'manifest-'.$suffix),
            'election_year' => $year,
            'title' => sprintf('ACMS %d Historical Election Archive %s', $year, $suffix),
            'source_platform_label' => 'Legacy Election Archive Inventory',
            'is_synthetic' => true,
            'roster_disposition' => LegacyElectionRosterDisposition::Preserved,
            'roster_absent_reason' => null,
            'roster_entry_count' => 0,
            'uses_current_roster_substitution' => false,
            'converts_participation_to_eligibility' => false,
            'certification_inferred' => false,
            'named_ballot_access_restricted' => true,
            'custody_status' => LegacyElectionCustodyStatus::RestrictedCustody,
            'authority_gates' => ['GATE-01', 'GATE-06'],
            'recorded_candidate_count' => 0,
            'unresolved_candidate_count' => 0,
            'recorded_ballot_count' => 0,
            'repeated_choice_ballot_count' => 0,
            'repeated_group_count' => 0,
            'total_recorded_selections' => 0,
            'recorded_result_summary' => [
                'sourceStatus' => 'historical_archive_only',
                'note' => 'Preserved under restricted custody without inferred certification.',
            ],
            'evidence_fingerprint' => hash('sha256', 'archive-'.$suffix),
            'preserved_at' => now(),
        ];
    }
}
