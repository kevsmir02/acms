<?php

namespace Tests\Feature;

use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\MigrationRehearsalMode;
use App\Enums\MigrationRehearsalStatus;
use App\Models\ConfirmedPayment;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\Member;
use App\Models\MigrationRehearsalRun;
use App\Models\MigrationSourceFreeze;
use App\Models\Obligation;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PDO;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MigrationRehearsalFreezeDeltaAndConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_freezes_source_rejects_unapproved_mutation_applies_final_delta_once_and_refuses_repeat_or_conflicting_delta(): void
    {
        Storage::fake('legacy_media');
        Storage::fake('historical_cogs_artifacts');
        Storage::fake('legacy_election_archives');

        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $cleanExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::Clean->value,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-H8-PRE-FREEZE',
        ]);
        $this->assertSame(0, $cleanExit, Artisan::output());

        $cleanRun = MigrationRehearsalRun::query()->latest('id')->firstOrFail();

        $deltaWithoutFreezeExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::ChangedInputFinalDelta->value,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-H8-DELTA-NO-FREEZE',
        ]);
        $this->assertSame(1, $deltaWithoutFreezeExit);
        $this->assertStringContainsString('must be frozen', strtolower(Artisan::output()));

        $freezeExit = Artisan::call('acms:freeze-migration-source', [
            '--rehearsal' => (string) $cleanRun->id,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--authorization-ref' => 'SYN-H8-FREEZE-01',
        ]);
        $this->assertSame(0, $freezeExit, Artisan::output());

        $freeze = MigrationSourceFreeze::query()->where('dataset_id', 'synthetic-legacy-rehearsal-v1')->sole();
        $this->assertFalse($freeze->final_delta_applied);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $freeze->freeze_digest_sha256);

        $unapprovedPostFreezeExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::Clean->value,
            '--manifest' => database_path('fixtures/legacy/synthetic-legacy-final-delta-v1.json'),
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-H8-UNAPPROVED-MUTATION',
        ]);
        $this->assertSame(1, $unapprovedPostFreezeExit);
        $this->assertStringContainsString('frozen', strtolower(Artisan::output()));

        $membersBeforeDelta = Member::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count();
        $obligationsBeforeDelta = Obligation::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count();
        $paymentsBeforeDelta = ConfirmedPayment::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count();

        $deltaExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::ChangedInputFinalDelta->value,
            '--manifest' => database_path('fixtures/legacy/synthetic-legacy-final-delta-v1.json'),
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-H8-FINAL-DELTA-01',
        ]);
        $this->assertSame(0, $deltaExit, Artisan::output());

        $deltaRun = MigrationRehearsalRun::query()->latest('id')->firstOrFail();
        $this->assertSame(MigrationRehearsalStatus::Completed, $deltaRun->status);
        $this->assertTrue($deltaRun->final_delta_applied);
        $this->assertSame(0, $deltaRun->manifest_unaccounted_count);

        $this->assertSame($membersBeforeDelta + 1, Member::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count());
        $this->assertSame($obligationsBeforeDelta + 2, Obligation::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count());
        $this->assertSame($paymentsBeforeDelta + 1, ConfirmedPayment::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count());

        $freeze->refresh();
        $this->assertTrue($freeze->final_delta_applied);
        $this->assertSame($deltaRun->final_delta_manifest_sha256, $freeze->final_delta_manifest_sha256);

        $repeatDeltaExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::ChangedInputFinalDelta->value,
            '--manifest' => database_path('fixtures/legacy/synthetic-legacy-final-delta-v1.json'),
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-H8-FINAL-DELTA-REPEAT',
        ]);
        $this->assertSame(1, $repeatDeltaExit);
        $this->assertStringContainsString('already been applied once', strtolower(Artisan::output()));

        $tmpDir = database_path('fixtures/legacy/_tmp-conflict-delta-'.uniqid('', true));
        mkdir($tmpDir, 0775, true);
        $conflictingManifest = $tmpDir.'/conflicting-delta.json';
        $deltaData = json_decode((string) file_get_contents(database_path('fixtures/legacy/synthetic-legacy-final-delta-v1.json')), true, 512, JSON_THROW_ON_ERROR);
        $deltaData['source_label'] = 'Conflicting Second Delta Snapshot';
        file_put_contents($conflictingManifest, json_encode($deltaData, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

        try {
            $secondDeltaExit = Artisan::call('acms:rehearse-migration', [
                '--mode' => MigrationRehearsalMode::ChangedInputFinalDelta->value,
                '--manifest' => $conflictingManifest,
                '--synthetic' => true,
                '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
                '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
                '--authorization-ref' => 'SYN-H8-FINAL-DELTA-CONFLICT',
            ]);
            $this->assertSame(1, $secondDeltaExit);
            $this->assertStringContainsString('conflicting second delta', strtolower(Artisan::output()));
        } finally {
            @unlink($conflictingManifest);
            @rmdir($tmpDir);
        }

        $this->assertSame($membersBeforeDelta + 1, Member::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count());
    }

    public function test_accounts_for_approved_exclusions_in_complete_manifest_reconciliation_with_zero_unaccounted(): void
    {
        Storage::fake('legacy_media');
        Storage::fake('historical_cogs_artifacts');
        Storage::fake('legacy_election_archives');

        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $this->artisan('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::Clean->value,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-H8-EXCL-PRE',
        ])->assertSuccessful();

        $run = MigrationRehearsalRun::query()->latest('id')->firstOrFail();

        $discrepancy = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $run->batch_id)
            ->whereNotNull('legacy_source_record_ref')
            ->firstOrFail();

        $discrepancy->update([
            'classification' => LegacyDiscrepancyClassification::SourceGap,
            'disposition_status' => LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded,
        ]);

        $this->artisan('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::UnchangedReplay->value,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-H8-EXCL-REPLAY',
        ])->assertSuccessful();

        $replayed = MigrationRehearsalRun::query()->latest('id')->firstOrFail();
        $this->assertGreaterThanOrEqual(1, $replayed->manifest_approved_exclusions_count);
        $this->assertSame(0, $replayed->manifest_unaccounted_count);
        $this->assertSame(
            $replayed->manifest_source_total_count,
            $replayed->manifest_operational_targets_count
                + $replayed->manifest_restricted_archives_count
                + $replayed->manifest_approved_exclusions_count
                + $replayed->manifest_unresolved_items_count,
        );
    }

    public function test_enforces_single_writer_across_competing_postgresql_processes_with_zero_duplicates(): void
    {
        $this->artisan('acms:prepare-test-database', ['--seed-synthetic' => true])
            ->assertSuccessful();

        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            (string) config('database.connections.pgsql.host'),
            (string) config('database.connections.pgsql.port'),
            (string) config('database.connections.pgsql.database'),
        );
        $holderPdo = new PDO(
            $dsn,
            (string) config('database.connections.pgsql.username'),
            (string) config('database.connections.pgsql.password'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );

        $lockKey = 'acms:migration_rehearsal_writer:synthetic-legacy-rehearsal-v1';
        $lockStmt = $holderPdo->prepare('SELECT pg_advisory_lock(hashtext(?))');
        $lockStmt->execute([$lockKey]);

        try {
            $blockedExit = Artisan::call('acms:rehearse-migration', [
                '--mode' => MigrationRehearsalMode::Clean->value,
                '--synthetic' => true,
                '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
                '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
                '--authorization-ref' => 'SYN-H8-LOCK-HELD',
            ]);

            $this->assertSame(1, $blockedExit);
            $this->assertStringContainsString('one-writer', strtolower(Artisan::output()));
            $this->assertSame(0, MigrationRehearsalRun::query()->count());
        } finally {
            $unlockStmt = $holderPdo->prepare('SELECT pg_advisory_unlock(hashtext(?))');
            $unlockStmt->execute([$lockKey]);
        }

        $env = $this->approvedCliEnv();

        $cmdA = [
            'php',
            'artisan',
            'acms:rehearse-migration',
            '--mode=clean',
            '--synthetic',
            '--operator='.SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian='.SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref=SYN-H8-CONC-A',
        ];
        $cmdB = [
            'php',
            'artisan',
            'acms:rehearse-migration',
            '--mode=clean',
            '--synthetic',
            '--operator='.SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian='.SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref=SYN-H8-CONC-B',
        ];

        $processA = new Process($cmdA, base_path(), $env);
        $processB = new Process($cmdB, base_path(), $env);
        $processA->setTimeout(60);
        $processB->setTimeout(60);

        try {
            $processA->start();
            $processB->start();
            $processA->wait();
            $processB->wait();

            $successCount = ($processA->isSuccessful() ? 1 : 0) + ($processB->isSuccessful() ? 1 : 0);
            $failureCount = (! $processA->isSuccessful() ? 1 : 0) + (! $processB->isSuccessful() ? 1 : 0);

            $this->assertGreaterThanOrEqual(
                1,
                $successCount,
                "Process A:\n".$processA->getOutput().$processA->getErrorOutput()
                ."\nProcess B:\n".$processB->getOutput().$processB->getErrorOutput(),
            );
            $this->assertSame(1, $successCount, 'Exactly one competing writer should succeed while the other fails closed.');
            $this->assertSame(1, $failureCount);
            $this->assertSame(0, MigrationRehearsalRun::query()->where('status', MigrationRehearsalStatus::Running)->count());
            $this->assertSame(1, MigrationRehearsalRun::query()->where('status', MigrationRehearsalStatus::Completed)->count());
        } finally {
            File::deleteDirectory(storage_path('app/private/legacy-media'));
            File::deleteDirectory(storage_path('app/private/historical-cogs-artifacts'));
            File::deleteDirectory(storage_path('app/private/legacy-election-archives'));
            $this->artisan('acms:prepare-test-database')->assertSuccessful();
        }
    }

    /** @return array<string, string> */
    private function approvedCliEnv(): array
    {
        return [
            'PATH' => (string) (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'),
            'APP_ENV' => 'testing',
            'APP_KEY' => (string) config('app.key'),
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => (string) config('database.connections.pgsql.host'),
            'DB_PORT' => (string) config('database.connections.pgsql.port'),
            'DB_DATABASE' => (string) config('database.connections.pgsql.database'),
            'DB_USERNAME' => (string) config('database.connections.pgsql.username'),
            'DB_PASSWORD' => (string) config('database.connections.pgsql.password'),
            'SESSION_DRIVER' => 'database',
            'ACMS_ALLOW_DESTRUCTIVE_TEST_DB' => 'true',
            'ACMS_TEST_DB_ALLOWED_HOSTS' => implode(',', (array) config('acms.test_database.allowed_hosts')),
            'ACMS_TEST_DB_ALLOWED_PORTS' => implode(',', array_map('strval', (array) config('acms.test_database.allowed_ports'))),
            'ACMS_TEST_DB_ALLOWED_DATABASES' => implode(',', (array) config('acms.test_database.allowed_databases')),
            'ACMS_TEST_DB_ALLOWED_USERNAMES' => implode(',', (array) config('acms.test_database.allowed_usernames')),
            'ACMS_ALLOW_SYNTHETIC_FIXTURES' => 'true',
            'ACMS_SYNTHETIC_FIXTURE_HOSTS' => implode(',', (array) config('acms.synthetic_fixtures.allowed_hosts')),
            'ACMS_SYNTHETIC_FIXTURE_PORTS' => implode(',', array_map('strval', (array) config('acms.synthetic_fixtures.allowed_ports'))),
            'ACMS_SYNTHETIC_FIXTURE_DATABASES' => implode(',', (array) config('acms.synthetic_fixtures.allowed_databases')),
            'ACMS_SYNTHETIC_FIXTURE_USERNAMES' => implode(',', (array) config('acms.synthetic_fixtures.allowed_usernames')),
        ];
    }
}
