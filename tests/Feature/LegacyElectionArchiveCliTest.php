<?php

namespace Tests\Feature;

use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyElectionArchiveRunAction;
use App\Enums\LegacyElectionCountScope;
use App\Enums\LegacyElectionCustodyStatus;
use App\Enums\LegacyElectionRosterDisposition;
use App\Enums\Permission;
use App\Models\CertifiedElectionResult;
use App\Models\Election;
use App\Models\ElectionBallot;
use App\Models\ElectionBallotSelection;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\ElectionVoterParticipation;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollVersion;
use App\Models\LegacyConversionRun;
use App\Models\LegacyElectionArchive;
use App\Models\LegacyElectionArchiveBallotEvidence;
use App\Models\LegacyElectionArchiveCandidate;
use App\Models\LegacyElectionArchiveCount;
use App\Models\LegacyElectionArchiveRosterEntry;
use App\Models\LegacyElectionArchiveRunItem;
use App\Models\LegacyImportBatch;
use App\Models\Member;
use App\Models\User;
use App\Support\LegacyStaging\LegacyElectionArchiveStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class LegacyElectionArchiveCliTest extends TestCase
{
    use RefreshDatabase;

    public function test_preserves_multi_election_archives_with_same_id_isolation_absent_roster_unresolved_candidates_repeated_groups_and_idempotent_replay(): void
    {
        Storage::fake('legacy_election_archives');

        $custodian = User::factory()->create(['email' => 'custodian.cli@synthetic.acms.test']);
        $custodian->grantPermission(Permission::ViewElectionArchives);
        $custodian->grantPermission(Permission::PreserveElectionArchives);

        $liveMember = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
        ]);
        $liveElection = Election::factory()->create([
            'title' => 'Operational 2026 Election',
            'election_code' => 'ACMS-2026-LIVE',
        ]);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $exitCode = Artisan::call('acms:preserve-legacy-election-archives', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $custodian->email,
            '--authorization-ref' => 'SYN-H7-CLI-01',
        ]);

        $output = Artisan::output();
        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('GATE-01', $output);
        $this->assertStringContainsString('GATE-06', $output);
        $this->assertStringNotContainsString('SECRET-VOTER-2022-ALPHA', $output);
        $this->assertStringNotContainsString('SECRET-VOTER-2023-ALPHA', $output);
        $this->assertStringNotContainsString('SECRET-VOTER-2024-ALPHA', $output);

        $this->assertSame(1, Election::query()->count());
        $this->assertSame($liveElection->id, Election::query()->sole()->id);
        $this->assertSame(0, ElectionPosition::query()->count());
        $this->assertSame(0, ElectionCandidate::query()->count());
        $this->assertSame(0, ElectionVoterRollVersion::query()->count());
        $this->assertSame(0, ElectionVoterRollEntry::query()->count());
        $this->assertSame(0, ElectionVoterParticipation::query()->count());
        $this->assertSame(0, ElectionBallot::query()->count());
        $this->assertSame(0, ElectionBallotSelection::query()->count());
        $this->assertSame(0, CertifiedElectionResult::query()->count());
        $this->assertSame(1, Member::query()->count());
        $this->assertSame($liveMember->id, Member::query()->sole()->id);

        $firstRun = LegacyConversionRun::query()
            ->where('conversion_scope', LegacyConversionScope::ElectionArchives)
            ->sole();

        $this->assertSame(LegacyConversionRunStatus::Completed, $firstRun->status);
        $this->assertSame(3, $firstRun->total_units_count);
        $this->assertSame(3, $firstRun->converted_units_count);
        $this->assertSame(0, $firstRun->reused_units_count);
        $this->assertSame(0, $firstRun->failed_units_count);

        $archive2022 = LegacyElectionArchive::query()
            ->where('stable_election_key', 'acms-election-2022')
            ->sole();
        $archive2023 = LegacyElectionArchive::query()
            ->where('stable_election_key', 'acms-election-2023')
            ->sole();
        $archive2024 = LegacyElectionArchive::query()
            ->where('stable_election_key', 'acms-election-2024')
            ->sole();

        $this->assertSame(LegacyElectionRosterDisposition::Preserved, $archive2022->roster_disposition);
        $this->assertSame(3, $archive2022->roster_entry_count);
        $this->assertSame(4, $archive2022->recorded_candidate_count);
        $this->assertSame(1, $archive2022->unresolved_candidate_count);
        $this->assertSame(3, $archive2022->recorded_ballot_count);
        $this->assertSame(2, $archive2022->repeated_choice_ballot_count);
        $this->assertSame(3, $archive2022->repeated_group_count);
        $this->assertSame(10, $archive2022->total_recorded_selections);
        $this->assertFalse($archive2022->uses_current_roster_substitution);
        $this->assertFalse($archive2022->converts_participation_to_eligibility);
        $this->assertFalse($archive2022->certification_inferred);
        $this->assertTrue($archive2022->named_ballot_access_restricted);
        $this->assertSame(LegacyElectionCustodyStatus::RestrictedCustody, $archive2022->custody_status);
        $this->assertSame(['GATE-01', 'GATE-06'], $archive2022->authority_gates);

        $cand1In2022 = LegacyElectionArchiveCandidate::query()
            ->where('election_archive_id', $archive2022->id)
            ->where('legacy_candidate_id', '1')
            ->sole();
        $cand1In2023 = LegacyElectionArchiveCandidate::query()
            ->where('election_archive_id', $archive2023->id)
            ->where('legacy_candidate_id', '1')
            ->sole();
        $cand1In2024 = LegacyElectionArchiveCandidate::query()
            ->where('election_archive_id', $archive2024->id)
            ->where('legacy_candidate_id', '1')
            ->sole();

        $this->assertSame('Dr. Aurora Bautista', $cand1In2022->candidate_name);
        $this->assertSame('Dr. Clarissa Mendoza', $cand1In2023->candidate_name);
        $this->assertSame('Dr. Gabriel Soriano', $cand1In2024->candidate_name);

        $unresolved999 = LegacyElectionArchiveCandidate::query()
            ->where('election_archive_id', $archive2022->id)
            ->where('legacy_candidate_id', '999')
            ->sole();

        $this->assertTrue($unresolved999->is_unresolved);
        $this->assertNull($unresolved999->candidate_name);
        $this->assertNotNull($unresolved999->unresolved_reason);

        $tally999 = LegacyElectionArchiveCount::query()
            ->where('election_archive_id', $archive2022->id)
            ->where('count_scope', LegacyElectionCountScope::CandidateTally)
            ->where('legacy_candidate_id', '999')
            ->sole();

        $this->assertTrue($tally999->is_unresolved_candidate);
        $this->assertSame(2, $tally999->recorded_count);
        $this->assertSame(2, $tally999->ballot_occurrences_count);
        $this->assertFalse($tally999->is_inferred_winner);

        $repeatedGroups2022 = LegacyElectionArchiveCount::query()
            ->where('election_archive_id', $archive2022->id)
            ->where('count_scope', LegacyElectionCountScope::RepeatedGroup)
            ->get();

        $this->assertCount(3, $repeatedGroups2022);
        $this->assertNotNull($repeatedGroups2022->firstWhere('legacy_group_key', 'slate-repeat-2022-a'));
        $this->assertNotNull($repeatedGroups2022->firstWhere('legacy_candidate_id', '1'));
        $this->assertNotNull($repeatedGroups2022->firstWhere('legacy_candidate_id', '2'));

        $this->assertSame(LegacyElectionRosterDisposition::Absent, $archive2024->roster_disposition);
        $this->assertSame(0, $archive2024->roster_entry_count);
        $this->assertSame(0, $archive2024->rosterEntries()->count());
        $this->assertFalse($archive2024->uses_current_roster_substitution);
        $this->assertNotNull($archive2024->roster_absent_reason);

        $this->assertSame(7, LegacyElectionArchiveBallotEvidence::query()->count());
        $storedFilesAfterFirstRun = Storage::disk('legacy_election_archives')->allFiles();
        $this->assertCount(7, $storedFilesAfterFirstRun);

        foreach (LegacyElectionArchiveBallotEvidence::query()->get() as $ballotEvidence) {
            $this->assertTrue($ballotEvidence->named_voter_redacted);
            $this->assertSame('restricted_ballot_vault', $ballotEvidence->custody_scope);
            Storage::disk('legacy_election_archives')->assertExists($ballotEvidence->sealed_evidence_storage_key);
            $rawBytes = Storage::disk('legacy_election_archives')->get($ballotEvidence->sealed_evidence_storage_key);
            $this->assertIsString($rawBytes);
            $this->assertSame($ballotEvidence->sealed_evidence_sha256, hash('sha256', $rawBytes));
            $this->assertStringNotContainsString('SECRET-VOTER-', $rawBytes);
        }

        $replayExitCode = Artisan::call('acms:preserve-legacy-election-archives', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $custodian->email,
            '--authorization-ref' => 'SYN-H7-CLI-REPLAY',
        ]);

        $this->assertSame(0, $replayExitCode, Artisan::output());

        $secondRun = LegacyConversionRun::query()
            ->where('conversion_scope', LegacyConversionScope::ElectionArchives)
            ->orderByDesc('id')
            ->firstOrFail();

        $this->assertSame(LegacyConversionRunStatus::Completed, $secondRun->status);
        $this->assertSame(3, $secondRun->total_units_count);
        $this->assertSame(0, $secondRun->converted_units_count);
        $this->assertSame(3, $secondRun->reused_units_count);

        $this->assertSame(3, LegacyElectionArchive::query()->count());
        $this->assertSame(8, LegacyElectionArchiveCandidate::query()->count());
        $this->assertSame(5, LegacyElectionArchiveRosterEntry::query()->count());
        $this->assertSame(7, LegacyElectionArchiveBallotEvidence::query()->count());
        $this->assertCount(7, Storage::disk('legacy_election_archives')->allFiles());

        $replayActions = LegacyElectionArchiveRunItem::query()
            ->where('conversion_run_id', $secondRun->id)
            ->pluck('run_action')
            ->map(static fn (LegacyElectionArchiveRunAction $action): string => $action->value)
            ->all();

        $this->assertSame(['reused', 'reused', 'reused'], $replayActions);
    }

    public function test_private_storage_failure_rolls_back_archive_persistence_cleanly_without_partial_rows_or_orphan_files(): void
    {
        Storage::fake('legacy_election_archives');

        $custodian = User::factory()->create(['email' => 'custodian.storagefail@synthetic.acms.test']);
        $custodian->grantPermission(Permission::PreserveElectionArchives);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $failingStorage = new class extends LegacyElectionArchiveStorage
        {
            private int $writeCount = 0;

            public function storeSealedBallotEvidence(
                string $datasetId,
                string $stableElectionKey,
                string $legacyBallotId,
                array $sealedPayload,
            ): array {
                $this->writeCount++;

                if ($this->writeCount >= 2) {
                    throw new RuntimeException('Simulated private ballot vault storage write failure.');
                }

                return parent::storeSealedBallotEvidence(
                    $datasetId,
                    $stableElectionKey,
                    $legacyBallotId,
                    $sealedPayload,
                );
            }
        };

        $this->app->instance(LegacyElectionArchiveStorage::class, $failingStorage);

        $exitCode = Artisan::call('acms:preserve-legacy-election-archives', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $custodian->email,
            '--authorization-ref' => 'SYN-H7-STORAGE-FAIL',
        ]);

        $this->assertSame(1, $exitCode);
        $this->assertSame(0, LegacyElectionArchive::query()->count());
        $this->assertSame(0, LegacyElectionArchiveCandidate::query()->count());
        $this->assertSame(0, LegacyElectionArchiveRosterEntry::query()->count());
        $this->assertSame(0, LegacyElectionArchiveCount::query()->count());
        $this->assertSame(0, LegacyElectionArchiveBallotEvidence::query()->count());
        $this->assertSame([], Storage::disk('legacy_election_archives')->allFiles());

        $failedRun = LegacyConversionRun::query()
            ->where('conversion_scope', LegacyConversionScope::ElectionArchives)
            ->sole();

        $this->assertSame(LegacyConversionRunStatus::Failed, $failedRun->status);
        $this->assertNotNull($failedRun->failed_at);
    }
}
