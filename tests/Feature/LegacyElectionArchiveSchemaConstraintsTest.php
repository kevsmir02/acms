<?php

namespace Tests\Feature;

use App\Enums\LegacyConversionScope;
use App\Enums\LegacyElectionCountScope;
use App\Enums\LegacyElectionCustodyStatus;
use App\Enums\LegacyElectionRosterDisposition;
use App\Enums\Permission;
use App\Models\LegacyConversionRun;
use App\Models\LegacyElectionArchive;
use App\Models\LegacyElectionArchiveBallotEvidence;
use App\Models\LegacyElectionArchiveCandidate;
use App\Models\LegacyElectionArchiveRosterEntry;
use App\Models\LegacyImportBatch;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class LegacyElectionArchiveSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_conversion_runs_accept_election_archives_scope_and_enforce_archive_invariants(): void
    {
        $batch = LegacyImportBatch::factory()->create();

        $run = LegacyConversionRun::factory()->create([
            'batch_id' => $batch->id,
            'conversion_scope' => LegacyConversionScope::ElectionArchives,
            'mapping_version' => 'election-archives-v1',
        ]);

        $this->assertSame(LegacyConversionScope::ElectionArchives, $run->conversion_scope);

        $archive2022 = LegacyElectionArchive::factory()->create([
            'batch_id' => $batch->id,
            'last_conversion_run_id' => $run->id,
            'source_dataset_id' => $batch->dataset_id,
            'stable_election_key' => 'acms-election-2022',
            'election_year' => 2022,
            'roster_disposition' => LegacyElectionRosterDisposition::Preserved,
            'roster_absent_reason' => null,
            'roster_entry_count' => 2,
        ]);

        $archive2023 = LegacyElectionArchive::factory()->create([
            'batch_id' => $batch->id,
            'last_conversion_run_id' => $run->id,
            'source_dataset_id' => $batch->dataset_id,
            'stable_election_key' => 'acms-election-2023',
            'election_year' => 2023,
            'roster_disposition' => LegacyElectionRosterDisposition::Absent,
            'roster_absent_reason' => 'Voter roster export absent from restricted archive inventory.',
            'roster_entry_count' => 0,
        ]);

        $this->assertNotSame($archive2022->id, $archive2023->id);

        try {
            LegacyElectionArchive::factory()->create([
                'batch_id' => $batch->id,
                'source_dataset_id' => $batch->dataset_id,
                'stable_election_key' => 'acms-election-2022',
                'election_year' => 2022,
            ]);
            $this->fail('Expected duplicate (source_dataset_id, stable_election_key) to fail.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        try {
            DB::table('legacy_election_archives')->insert([
                'batch_id' => $batch->id,
                'stable_election_key' => 'acms-election-invalid-sub',
                'source_dataset_id' => $batch->dataset_id,
                'source_version' => 'v1',
                'source_election_ref' => 'legacy-2021',
                'manifest_sha256' => str_repeat('a', 64),
                'election_year' => 2021,
                'title' => 'Invalid Substitution Attempt',
                'source_platform_label' => 'Legacy Archive',
                'is_synthetic' => true,
                'roster_disposition' => LegacyElectionRosterDisposition::Absent->value,
                'roster_absent_reason' => 'Absent',
                'roster_entry_count' => 0,
                'uses_current_roster_substitution' => true,
                'converts_participation_to_eligibility' => false,
                'certification_inferred' => false,
                'named_ballot_access_restricted' => true,
                'custody_status' => LegacyElectionCustodyStatus::RestrictedCustody->value,
                'authority_gates' => json_encode(['GATE-01', 'GATE-06'], JSON_THROW_ON_ERROR),
                'recorded_result_summary' => json_encode([], JSON_THROW_ON_ERROR),
                'evidence_fingerprint' => str_repeat('b', 64),
                'preserved_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('Expected uses_current_roster_substitution = true to be rejected by PostgreSQL CHECK.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        try {
            DB::table('legacy_election_archives')->insert([
                'batch_id' => $batch->id,
                'stable_election_key' => 'acms-election-invalid-cert',
                'source_dataset_id' => $batch->dataset_id,
                'source_version' => 'v1',
                'source_election_ref' => 'legacy-2021b',
                'manifest_sha256' => str_repeat('a', 64),
                'election_year' => 2021,
                'title' => 'Invalid Inferred Certification Attempt',
                'source_platform_label' => 'Legacy Archive',
                'is_synthetic' => true,
                'roster_disposition' => LegacyElectionRosterDisposition::Absent->value,
                'roster_absent_reason' => 'Absent',
                'roster_entry_count' => 0,
                'uses_current_roster_substitution' => false,
                'converts_participation_to_eligibility' => false,
                'certification_inferred' => true,
                'named_ballot_access_restricted' => true,
                'custody_status' => LegacyElectionCustodyStatus::RestrictedCustody->value,
                'authority_gates' => json_encode(['GATE-01', 'GATE-06'], JSON_THROW_ON_ERROR),
                'recorded_result_summary' => json_encode([], JSON_THROW_ON_ERROR),
                'evidence_fingerprint' => str_repeat('c', 64),
                'preserved_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('Expected certification_inferred = true to be rejected by PostgreSQL CHECK.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        try {
            DB::table('legacy_election_archives')->insert([
                'batch_id' => $batch->id,
                'stable_election_key' => 'acms-election-invalid-absent-count',
                'source_dataset_id' => $batch->dataset_id,
                'source_version' => 'v1',
                'source_election_ref' => 'legacy-2021c',
                'manifest_sha256' => str_repeat('a', 64),
                'election_year' => 2021,
                'title' => 'Invalid Absent Roster With Entries',
                'source_platform_label' => 'Legacy Archive',
                'is_synthetic' => true,
                'roster_disposition' => LegacyElectionRosterDisposition::Absent->value,
                'roster_absent_reason' => 'Absent',
                'roster_entry_count' => 5,
                'uses_current_roster_substitution' => false,
                'converts_participation_to_eligibility' => false,
                'certification_inferred' => false,
                'named_ballot_access_restricted' => true,
                'custody_status' => LegacyElectionCustodyStatus::RestrictedCustody->value,
                'authority_gates' => json_encode(['GATE-01', 'GATE-06'], JSON_THROW_ON_ERROR),
                'recorded_result_summary' => json_encode([], JSON_THROW_ON_ERROR),
                'evidence_fingerprint' => str_repeat('d', 64),
                'preserved_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('Expected absent roster with non-zero roster_entry_count to be rejected.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    public function test_same_legacy_ids_coexist_across_elections_while_unresolved_and_custody_checks_hold(): void
    {
        $batch = LegacyImportBatch::factory()->create();
        $archiveA = LegacyElectionArchive::factory()->create([
            'batch_id' => $batch->id,
            'source_dataset_id' => $batch->dataset_id,
            'stable_election_key' => 'acms-election-2022',
            'election_year' => 2022,
        ]);
        $archiveB = LegacyElectionArchive::factory()->create([
            'batch_id' => $batch->id,
            'source_dataset_id' => $batch->dataset_id,
            'stable_election_key' => 'acms-election-2023',
            'election_year' => 2023,
        ]);

        $candA = LegacyElectionArchiveCandidate::query()->create([
            'election_archive_id' => $archiveA->id,
            'legacy_candidate_id' => '1',
            'legacy_position_code' => 'BOARD',
            'legacy_position_title' => 'Board of Directors',
            'candidate_name' => 'Dr. Aurora Bautista',
            'is_unresolved' => false,
            'unresolved_reason' => null,
            'preserved_metadata' => ['slot' => 1],
        ]);

        $candB = LegacyElectionArchiveCandidate::query()->create([
            'election_archive_id' => $archiveB->id,
            'legacy_candidate_id' => '1',
            'legacy_position_code' => 'BOARD',
            'legacy_position_title' => 'Board of Directors',
            'candidate_name' => 'Dr. Clarissa Mendoza',
            'is_unresolved' => false,
            'unresolved_reason' => null,
            'preserved_metadata' => ['slot' => 1],
        ]);

        $unresolved = LegacyElectionArchiveCandidate::query()->create([
            'election_archive_id' => $archiveA->id,
            'legacy_candidate_id' => '999',
            'legacy_position_code' => null,
            'legacy_position_title' => null,
            'candidate_name' => null,
            'is_unresolved' => true,
            'unresolved_reason' => 'Referenced in legacy ballots without candidate roster entry.',
            'preserved_metadata' => [],
        ]);

        $this->assertSame('1', $candA->legacy_candidate_id);
        $this->assertSame('1', $candB->legacy_candidate_id);
        $this->assertTrue($unresolved->is_unresolved);

        $rosterA = LegacyElectionArchiveRosterEntry::query()->create([
            'election_archive_id' => $archiveA->id,
            'legacy_roster_id' => '101',
            'legacy_member_ref' => 'syn-member-101',
            'historical_standing_label' => 'Eligible',
            'participated_flag' => true,
            'entry_fingerprint' => str_repeat('1', 64),
            'preserved_metadata' => [],
        ]);

        $rosterB = LegacyElectionArchiveRosterEntry::query()->create([
            'election_archive_id' => $archiveB->id,
            'legacy_roster_id' => '101',
            'legacy_member_ref' => 'syn-member-101',
            'historical_standing_label' => 'Eligible',
            'participated_flag' => false,
            'entry_fingerprint' => str_repeat('2', 64),
            'preserved_metadata' => [],
        ]);

        $this->assertSame('101', $rosterA->legacy_roster_id);
        $this->assertSame('101', $rosterB->legacy_roster_id);

        $ballotA = LegacyElectionArchiveBallotEvidence::query()->create([
            'election_archive_id' => $archiveA->id,
            'legacy_ballot_id' => 'B-001',
            'custody_scope' => 'restricted_ballot_vault',
            'named_voter_redacted' => true,
            'has_repeated_choices' => true,
            'has_unresolved_candidates' => false,
            'selection_count' => 3,
            'distinct_candidate_count' => 2,
            'repeated_candidate_ids' => ['1'],
            'unresolved_candidate_ids' => [],
            'source_cast_at_raw' => '2022-03-14',
            'sealed_evidence_disk' => 'legacy_election_archives',
            'sealed_evidence_storage_key' => 'sealed/2022/b-001.json',
            'sealed_evidence_sha256' => str_repeat('a', 64),
            'sealed_evidence_size_bytes' => 128,
            'evidence_fingerprint' => str_repeat('b', 64),
        ]);

        $ballotB = LegacyElectionArchiveBallotEvidence::query()->create([
            'election_archive_id' => $archiveB->id,
            'legacy_ballot_id' => 'B-001',
            'custody_scope' => 'restricted_ballot_vault',
            'named_voter_redacted' => true,
            'has_repeated_choices' => false,
            'has_unresolved_candidates' => false,
            'selection_count' => 1,
            'distinct_candidate_count' => 1,
            'repeated_candidate_ids' => [],
            'unresolved_candidate_ids' => [],
            'source_cast_at_raw' => '2023-03-14',
            'sealed_evidence_disk' => 'legacy_election_archives',
            'sealed_evidence_storage_key' => 'sealed/2023/b-001.json',
            'sealed_evidence_sha256' => str_repeat('c', 64),
            'sealed_evidence_size_bytes' => 128,
            'evidence_fingerprint' => str_repeat('d', 64),
        ]);

        $this->assertSame('B-001', $ballotA->legacy_ballot_id);
        $this->assertSame('B-001', $ballotB->legacy_ballot_id);

        try {
            DB::table('legacy_election_archive_counts')->insert([
                'election_archive_id' => $archiveA->id,
                'count_scope' => LegacyElectionCountScope::RecordedResult->value,
                'legacy_group_key' => 'result:invalid',
                'legacy_candidate_id' => '1',
                'archive_candidate_id' => $candA->id,
                'is_unresolved_candidate' => false,
                'group_label' => 'Invalid Inferred Winner',
                'recorded_count' => 10,
                'ballot_occurrences_count' => 10,
                'is_inferred_winner' => true,
                'preserved_metadata' => json_encode([], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('Expected is_inferred_winner = true to be rejected by PostgreSQL CHECK.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        try {
            DB::table('legacy_election_archive_ballot_evidences')->insert([
                'election_archive_id' => $archiveA->id,
                'legacy_ballot_id' => 'B-UNREDACTED',
                'custody_scope' => 'restricted_ballot_vault',
                'named_voter_redacted' => false,
                'has_repeated_choices' => false,
                'has_unresolved_candidates' => false,
                'selection_count' => 1,
                'distinct_candidate_count' => 1,
                'repeated_candidate_ids' => json_encode([], JSON_THROW_ON_ERROR),
                'unresolved_candidate_ids' => json_encode([], JSON_THROW_ON_ERROR),
                'sealed_evidence_disk' => 'legacy_election_archives',
                'sealed_evidence_storage_key' => 'sealed/2022/b-unredacted.json',
                'sealed_evidence_sha256' => str_repeat('e', 64),
                'sealed_evidence_size_bytes' => 128,
                'evidence_fingerprint' => str_repeat('f', 64),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('Expected named_voter_redacted = false to be rejected by PostgreSQL CHECK.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    public function test_policy_strictly_separates_ballot_custodian_authority_and_blocks_named_ballot_disclosure(): void
    {
        $archive = LegacyElectionArchive::factory()->create();

        $custodian = User::factory()->create();
        $custodian->grantPermission(Permission::ViewElectionArchives);
        $custodian->grantPermission(Permission::PreserveElectionArchives);

        $electionOperator = User::factory()->create();
        $electionOperator->grantPermission(Permission::ViewElections);
        $electionOperator->grantPermission(Permission::ManageElectionSetup);
        $electionOperator->grantPermission(Permission::ViewElectionCounts);
        $electionOperator->grantPermission(Permission::CertifyElectionResults);

        $reconciliationOfficer = User::factory()->create();
        $reconciliationOfficer->grantPermission(Permission::ViewMigrationReconciliation);
        $reconciliationOfficer->grantPermission(Permission::RecordMigrationDispositions);

        $this->assertTrue(Gate::forUser($custodian)->allows('viewAny', LegacyElectionArchive::class));
        $this->assertTrue(Gate::forUser($custodian)->allows('view', $archive));
        $this->assertTrue(Gate::forUser($custodian)->allows('downloadCustodyDossier', $archive));
        $this->assertTrue(Gate::forUser($custodian)->allows('preserve', LegacyElectionArchive::class));
        $this->assertFalse(Gate::forUser($custodian)->allows('discloseNamedBallots', $archive));
        $this->assertFalse(Gate::forUser($custodian)->allows('promoteToCertifiedResult', $archive));

        $this->assertFalse(Gate::forUser($electionOperator)->allows('viewAny', LegacyElectionArchive::class));
        $this->assertFalse(Gate::forUser($electionOperator)->allows('view', $archive));
        $this->assertFalse(Gate::forUser($electionOperator)->allows('preserve', LegacyElectionArchive::class));

        $this->assertFalse(Gate::forUser($reconciliationOfficer)->allows('viewAny', LegacyElectionArchive::class));
        $this->assertFalse(Gate::forUser($reconciliationOfficer)->allows('preserve', LegacyElectionArchive::class));
    }
}
