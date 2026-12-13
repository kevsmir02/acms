<?php

namespace Tests\Feature;

use App\Enums\HistoricalCogsImportRunStatus;
use App\Models\HistoricalCogsImportRun;
use App\Models\HistoricalCogsRecord;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use Tests\TestCase;

class HistoricalCogsImportConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_competing_postgresql_transactions_prevent_concurrent_active_historical_cogs_imports(): void
    {
        Storage::fake('historical_cogs_artifacts');

        config()->set('acms.synthetic_fixtures.enabled', true);
        config()->set('acms.synthetic_fixtures.allowed_databases', [
            (string) config('database.connections.pgsql.database'),
        ]);
        app(SyntheticFixtureSeeder::class)->seed();

        $activeRun = HistoricalCogsImportRun::factory()->create([
            'dataset_id' => 'synthetic-historical-cogs-v1',
            'status' => HistoricalCogsImportRunStatus::Running,
            'completed_at' => null,
            'failed_at' => null,
        ]);

        $exitCode = Artisan::call('acms:import-historical-cogs', [
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--authorization-ref' => 'SYN-H6-CONCURRENT-01',
        ]);
        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('already active', $output);
        $this->assertSame(0, HistoricalCogsRecord::query()->count());
        $this->assertSame(1, HistoricalCogsImportRun::query()->count());

        $activeRun->update([
            'status' => HistoricalCogsImportRunStatus::Completed,
            'completed_at' => now()->utc(),
        ]);

        $config = config('database.connections.pgsql');
        $this->assertIsArray($config);
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            (string) $config['host'],
            (string) $config['port'],
            (string) $config['database'],
        );

        $pdoA = new PDO($dsn, (string) $config['username'], (string) $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $pdoB = new PDO($dsn, (string) $config['username'], (string) $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        try {
            $pdoA->beginTransaction();
            $pdoB->beginTransaction();

            $lockKey = 'acms:historical_cogs_import:synthetic-historical-cogs-v1';
            $stmtA = $pdoA->prepare('SELECT pg_try_advisory_xact_lock(hashtext(?)) AS acquired');
            $stmtA->execute([$lockKey]);
            $acquiredA = (bool) $stmtA->fetchColumn();

            $stmtB = $pdoB->prepare('SELECT pg_try_advisory_xact_lock(hashtext(?)) AS acquired');
            $stmtB->execute([$lockKey]);
            $acquiredB = (bool) $stmtB->fetchColumn();

            $this->assertTrue($acquiredA);
            $this->assertFalse($acquiredB);

            $pdoA->rollBack();
            $pdoB->rollBack();
        } finally {
            if ($pdoA->inTransaction()) {
                $pdoA->rollBack();
            }

            if ($pdoB->inTransaction()) {
                $pdoB->rollBack();
            }

            DB::connection('pgsql')->reconnect();
        }
    }
}
