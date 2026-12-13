<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacyElectionRosterDisposition;

final readonly class ValidatedElectionArchiveEntry
{
    /**
     * @param  list<array{legacy_roster_id: string, legacy_member_ref: string|null, historical_standing_label: string|null, participated: bool|null}>  $roster
     * @param  list<array{legacy_candidate_id: string, legacy_position_code: string|null, legacy_position_title: string|null, candidate_name: string, matched_member_legacy_ref: string|null}>  $candidates
     * @param  list<array{legacy_ballot_id: string, source_cast_at_raw: string|null, legacy_voter_ref: string|null, selected_candidate_ids: list<string>}>  $ballots
     * @param  list<array{group_key: string, group_label: string, repeated_member_ids: list<string>, recorded_count: int, ballot_occurrences_count: int}>  $recordedRepeatedGroups
     * @param  list<array{result_key: string, legacy_candidate_id: string|null, legacy_position_code: string|null, label: string, recorded_count: int, recorded_source_status: string|null}>  $recordedResults
     * @param  array<string, mixed>  $recordedResultSummary
     */
    public function __construct(
        public string $stableElectionKey,
        public string $sourceElectionRef,
        public int $electionYear,
        public string $title,
        public LegacyElectionRosterDisposition $rosterDisposition,
        public ?string $rosterAbsentReason,
        public array $roster,
        public array $candidates,
        public array $ballots,
        public array $recordedRepeatedGroups,
        public array $recordedResults,
        public array $recordedResultSummary,
    ) {}
}
