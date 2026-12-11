<?php

namespace Tests\Feature;

use App\Models\PmaRemittanceFiling;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PmaRemittanceFilingConcurrencyTest extends TestCase
{
    private string $tempArtifactRoot = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('acms:prepare-test-database')->assertSuccessful();
        $this->tempArtifactRoot = storage_path('framework/testing/pma-filings-concurrency-'.uniqid('', true));
        File::ensureDirectoryExists($this->tempArtifactRoot);
    }

    protected function tearDown(): void
    {
        try {
            if ($this->tempArtifactRoot !== '' && File::isDirectory($this->tempArtifactRoot)) {
                File::deleteDirectory($this->tempArtifactRoot);
            }

            $this->artisan('acms:prepare-test-database');
        } finally {
            parent::tearDown();
        }
    }

    public function test_concurrent_duplicate_filing_submissions_yield_single_effective_filing_and_single_artifact(): void
    {
        $actor = User::factory()->create(['member_id' => null]);

        $submitScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            config()->set('filesystems.disks.pma_remittance_filings.root', $argv[2]);
            $tmpFile = tempnam(sys_get_temp_dir(), 'acms_pma_');
            file_put_contents($tmpFile, "%PDF-1.4\n%concurrent-identical-filing\n%%EOF\n");
            $upload = new Illuminate\Http\UploadedFile($tmpFile, 'remittance.pdf', 'application/pdf', null, true);
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            $action = $app->make(App\Actions\Pma\RecordPmaRemittanceFiling::class);
            try {
                $result = $action->execute(
                    actor: $actor,
                    reportReference: 'PMA-CONCURRENT-2026-06',
                    evidenceMode: App\Enums\PmaFilingEvidenceMode::PrivateArtifact,
                    remittanceDate: Carbon\CarbonImmutable::createFromFormat('!Y-m-d', '2026-06-15', 'UTC'),
                    remittanceDateUnknown: false,
                    filingDate: Carbon\CarbonImmutable::createFromFormat('!Y-m-d', '2026-06-18', 'UTC'),
                    filingDateUnknown: false,
                    artifactFile: $upload,
                    externalCustodyLocation: null,
                    externalEvidenceReference: null,
                    externalReferenceAttribution: null,
                    provenanceNotes: 'Concurrent duplicate check',
                    idempotencyKey: 'concurrent-key-1',
                );
                echo ($result->wasReplay ? 'REPLAY:' : 'CREATED:').$result->filing->id;
            } finally {
                @unlink($tmpFile);
            }
        PHP;

        $processOne = new Process(
            ['php', '-r', $submitScript, (string) $actor->id, $this->tempArtifactRoot],
            base_path(),
            $this->approvedChildEnv(),
        );
        $processOne->setTimeout(20);

        $processTwo = new Process(
            ['php', '-r', $submitScript, (string) $actor->id, $this->tempArtifactRoot],
            base_path(),
            $this->approvedChildEnv(),
        );
        $processTwo->setTimeout(20);

        $processOne->start();
        $processTwo->start();

        $processOne->wait();
        $processTwo->wait();

        $this->assertTrue($processOne->isSuccessful(), $processOne->getOutput().$processOne->getErrorOutput());
        $this->assertTrue($processTwo->isSuccessful(), $processTwo->getOutput().$processTwo->getErrorOutput());

        $filing = PmaRemittanceFiling::query()->firstOrFail();

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            'CREATED:'.$filing->id,
            'REPLAY:'.$filing->id,
        ], $outcomes);

        $this->assertSame(1, PmaRemittanceFiling::query()->count());
        $this->assertCount(1, File::files($this->tempArtifactRoot));
    }

    /** @return array<string, string> */
    private function approvedChildEnv(): array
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
            'ACMS_SYNTHETIC_FIXTURE_DATABASES' => implode(',', (array) config('acms.synthetic_fixtures.allowed_databases')),
        ];
    }
}
