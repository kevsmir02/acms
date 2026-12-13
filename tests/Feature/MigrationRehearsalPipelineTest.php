<?php

namespace Tests\Feature;

use App\Enums\MigrationRehearsalMode;
use App\Enums\MigrationRehearsalStatus;
use App\Enums\MigrationRepairPolicyMode;
use App\Enums\MigrationReverseTransferStatus;
use App\Models\ConfirmedPayment;
use App\Models\HistoricalCogsRecord;
use App\Models\LegacyElectionArchive;
use App\Models\LegacyElectionArchiveBallotEvidence;
use App\Models\LegacyMediaArtifact;
use App\Models\Member;
use App\Models\MigrationRehearsalRun;
use App\Models\Obligation;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MigrationRehearsalPipelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_rehearses_clean_interrupted_resumed_and_unchanged_replay_runs_with_complete_manifest_reconciliation(): void
    {
        Storage::fake('legacy_media');
        Storage::fake('historical_cogs_artifacts');
        Storage::fake('legacy_election_archives');

        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $interruptedExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::Interrupted->value,
            '--interrupt-after' => 'convert_obligations',
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-H8-INT-01',
        ]);

        $this->assertSame(2, $interruptedExit, Artisan::output());

        $interruptedRun = MigrationRehearsalRun::query()->latest('id')->firstOrFail();
        $this->assertSame(MigrationRehearsalStatus::Interrupted, $interruptedRun->status);
        $this->assertSame('convert_obligations', $interruptedRun->checkpoint_stage);
        $this->assertTrue($interruptedRun->operational_writes_started);
        $this->assertSame(MigrationRepairPolicyMode::ForwardRepairDefault, $interruptedRun->repair_policy_mode);
        $this->assertSame(0, ConfirmedPayment::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count());
        $this->assertSame(0, LegacyMediaArtifact::query()->count());
        $this->assertSame(0, HistoricalCogsRecord::query()->count());
        $this->assertSame(0, LegacyElectionArchive::query()->count());

        $resumedExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::Resumed->value,
            '--resume-rehearsal' => (string) $interruptedRun->id,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-H8-RESUME-01',
        ]);

        $this->assertSame(0, $resumedExit, Artisan::output());

        $resumedRun = MigrationRehearsalRun::query()->latest('id')->firstOrFail();
        $this->assertSame(MigrationRehearsalStatus::Completed, $resumedRun->status);
        $this->assertSame($interruptedRun->id, $resumedRun->parent_rehearsal_run_id);
        $this->assertSame(0, $resumedRun->manifest_unaccounted_count);
        $this->assertSame(
            $resumedRun->manifest_source_total_count,
            $resumedRun->manifest_operational_targets_count
                + $resumedRun->manifest_restricted_archives_count
                + $resumedRun->manifest_approved_exclusions_count
                + $resumedRun->manifest_unresolved_items_count,
        );
        $this->assertGreaterThan(0, $resumedRun->manifest_operational_targets_count);
        $this->assertGreaterThan(0, $resumedRun->manifest_restricted_archives_count);
        $this->assertGreaterThan(0, $resumedRun->manifest_unresolved_items_count);
        $this->assertFalse($resumedRun->live_cutover_authorized);
        $this->assertSame(MigrationReverseTransferStatus::HeldPendingReleaseAuthority, $resumedRun->reverse_transfer_status);

        $membersAfterResume = Member::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count();
        $obligationsAfterResume = Obligation::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count();
        $confirmedPaymentsAfterResume = ConfirmedPayment::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count();
        $mediaArtifactsAfterResume = LegacyMediaArtifact::query()->count();
        $historicalCogsAfterResume = HistoricalCogsRecord::query()->count();
        $electionArchivesAfterResume = LegacyElectionArchive::query()->count();
        $sealedBallotsAfterResume = LegacyElectionArchiveBallotEvidence::query()->count();

        $this->assertGreaterThan(0, $membersAfterResume);
        $this->assertGreaterThan(0, $obligationsAfterResume);
        $this->assertGreaterThan(0, $confirmedPaymentsAfterResume);
        $this->assertSame(11, $mediaArtifactsAfterResume);
        $this->assertSame(6, $historicalCogsAfterResume);
        $this->assertSame(3, $electionArchivesAfterResume);
        $this->assertSame(7, $sealedBallotsAfterResume);

        $mediaFilesAfterResume = Storage::disk('legacy_media')->allFiles();
        $cogsFilesAfterResume = Storage::disk('historical_cogs_artifacts')->allFiles();
        $electionFilesAfterResume = Storage::disk('legacy_election_archives')->allFiles();

        $replayExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::UnchangedReplay->value,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-H8-REPLAY-01',
        ]);

        $this->assertSame(0, $replayExit, Artisan::output());

        $replayRun = MigrationRehearsalRun::query()->latest('id')->firstOrFail();
        $this->assertSame(MigrationRehearsalStatus::Completed, $replayRun->status);
        $this->assertSame(0, $replayRun->manifest_unaccounted_count);

        $this->assertSame($membersAfterResume, Member::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count());
        $this->assertSame($obligationsAfterResume, Obligation::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count());
        $this->assertSame($confirmedPaymentsAfterResume, ConfirmedPayment::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count());
        $this->assertSame($mediaArtifactsAfterResume, LegacyMediaArtifact::query()->count());
        $this->assertSame($historicalCogsAfterResume, HistoricalCogsRecord::query()->count());
        $this->assertSame($electionArchivesAfterResume, LegacyElectionArchive::query()->count());
        $this->assertSame($sealedBallotsAfterResume, LegacyElectionArchiveBallotEvidence::query()->count());

        $this->assertSame($mediaFilesAfterResume, Storage::disk('legacy_media')->allFiles());
        $this->assertSame($cogsFilesAfterResume, Storage::disk('historical_cogs_artifacts')->allFiles());
        $this->assertSame($electionFilesAfterResume, Storage::disk('legacy_election_archives')->allFiles());

        $snapshot = $replayRun->reconciliation_snapshot;
        $this->assertArrayHasKey('targetCounts', $snapshot);
        $this->assertArrayHasKey('signedMonetaryTotals', $snapshot);
        $this->assertArrayHasKey('artifactHashes', $snapshot);
        $this->assertArrayHasKey('ownershipLinks', $snapshot);
        $this->assertArrayHasKey('deniedAccessChecks', $snapshot);
        $this->assertNotEmpty($snapshot['artifactHashes']);
        $this->assertSame(0, $replayRun->stage_results['convert_members']['converted'] ?? -1);
        $this->assertGreaterThan(0, $replayRun->stage_results['convert_members']['reused'] ?? 0);
        $this->assertSame(0, $replayRun->stage_results['import_historical_cogs']['imported'] ?? -1);
        $this->assertSame(6, $replayRun->stage_results['import_historical_cogs']['unchanged'] ?? 0);
        $this->assertSame(0, $replayRun->stage_results['preserve_election_archives']['preserved'] ?? -1);
        $this->assertSame(3, $replayRun->stage_results['preserve_election_archives']['reused'] ?? 0);
    }

    public function test_demonstrates_pre_write_rollback_with_zero_mutations_and_refuses_post_write_rollback_and_reverse_transfer(): void
    {
        Storage::fake('legacy_media');
        Storage::fake('historical_cogs_artifacts');
        Storage::fake('legacy_election_archives');

        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $preWriteMemberCount = Member::query()->count();
        $preWriteObligationCount = Obligation::query()->count();

        $abortExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::Clean->value,
            '--simulate-pre-write-abort' => true,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-H8-PREWRITE-ROLLBACK',
        ]);

        $this->assertSame(1, $abortExit, Artisan::output());

        $rolledBackRun = MigrationRehearsalRun::query()->latest('id')->firstOrFail();
        $this->assertSame(MigrationRehearsalStatus::RolledBackPreWrite, $rolledBackRun->status);
        $this->assertFalse($rolledBackRun->operational_writes_started);
        $this->assertSame(MigrationRepairPolicyMode::PreWriteRollbackAvailable, $rolledBackRun->repair_policy_mode);
        $this->assertSame($preWriteMemberCount, Member::query()->count());
        $this->assertSame($preWriteObligationCount, Obligation::query()->count());
        $this->assertSame([], Storage::disk('legacy_media')->allFiles());
        $this->assertSame([], Storage::disk('historical_cogs_artifacts')->allFiles());
        $this->assertSame([], Storage::disk('legacy_election_archives')->allFiles());

        $cleanExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::Clean->value,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-H8-CLEAN-01',
        ]);

        $this->assertSame(0, $cleanExit, Artisan::output());

        $completedRun = MigrationRehearsalRun::query()->latest('id')->firstOrFail();
        $this->assertSame(MigrationRehearsalStatus::Completed, $completedRun->status);
        $this->assertTrue($completedRun->operational_writes_started);
        $this->assertSame(MigrationRepairPolicyMode::ForwardRepairDefault, $completedRun->repair_policy_mode);

        $postWriteRollbackExit = Artisan::call('acms:rehearsal-evaluate-rollback', [
            '--rehearsal' => (string) $completedRun->id,
            '--action' => 'rollback',
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
        ]);

        $this->assertSame(1, $postWriteRollbackExit);
        $this->assertStringContainsString('forward repair', strtolower(Artisan::output()));

        $reverseTransferExit = Artisan::call('acms:rehearsal-evaluate-rollback', [
            '--rehearsal' => (string) $completedRun->id,
            '--action' => 'reverse_transfer',
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
        ]);

        $reverseOutput = Artisan::output();
        $this->assertSame(1, $reverseTransferExit);
        $this->assertStringContainsString('GATE-02', $reverseOutput);
        $this->assertStringContainsString('release authority', strtolower($reverseOutput));
    }
}
