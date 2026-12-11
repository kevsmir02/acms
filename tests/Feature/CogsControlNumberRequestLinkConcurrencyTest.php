<?php

namespace Tests\Feature;

use App\Models\CogsControlNumberRequestLink;
use App\Models\PmaRemittanceFiling;
use App\Models\User;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class CogsControlNumberRequestLinkConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('acms:prepare-test-database')->assertSuccessful();
    }

    protected function tearDown(): void
    {
        try {
            $this->artisan('acms:prepare-test-database');
        } finally {
            parent::tearDown();
        }
    }

    public function test_concurrent_duplicate_cogs_request_links_yield_single_effective_link(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $filing = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-CONCURRENT-LINK-2026',
            'recorded_by_user_id' => $actor->id,
        ]);

        $submitScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            $filing = App\Models\PmaRemittanceFiling::query()->findOrFail((int) $argv[2]);
            $action = $app->make(App\Actions\Pma\LinkCogsControlNumberRequest::class);
            $result = $action->execute(
                actor: $actor,
                filing: $filing,
                requestReference: 'COGS-CONCURRENT-2026-07-001',
                relationshipEvidenceBasis: 'Matched PMA National email acknowledgment for concurrent link check.',
                externalCustodyReference: 'Secretariat COGS Binder 2026-07 Tab 3',
                relationshipConfirmed: true,
                idempotencyKey: 'concurrent-cogs-key-1',
            );
            echo ($result->wasReplay ? 'REPLAY:' : 'CREATED:').$result->requestLink->id;
        PHP;

        $processOne = new Process(
            ['php', '-r', $submitScript, (string) $actor->id, (string) $filing->id],
            base_path(),
            $this->approvedChildEnv(),
        );
        $processOne->setTimeout(20);

        $processTwo = new Process(
            ['php', '-r', $submitScript, (string) $actor->id, (string) $filing->id],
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

        $link = CogsControlNumberRequestLink::query()->firstOrFail();

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            'CREATED:'.$link->id,
            'REPLAY:'.$link->id,
        ], $outcomes);

        $this->assertSame(1, CogsControlNumberRequestLink::query()->count());
    }

    public function test_concurrent_conflicting_cogs_request_links_across_filings_preserve_winner_and_reject_conflict(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $filingOne = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-CONCURRENT-FILING-1',
            'recorded_by_user_id' => $actor->id,
        ]);
        $filingTwo = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-CONCURRENT-FILING-2',
            'recorded_by_user_id' => $actor->id,
        ]);

        $submitScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            $filing = App\Models\PmaRemittanceFiling::query()->findOrFail((int) $argv[2]);
            $requestRef = $argv[3];
            $action = $app->make(App\Actions\Pma\LinkCogsControlNumberRequest::class);
            try {
                $result = $action->execute(
                    actor: $actor,
                    filing: $filing,
                    requestReference: $requestRef,
                    relationshipEvidenceBasis: 'Concurrent conflict verification basis for filing '.$filing->id,
                    externalCustodyReference: null,
                    relationshipConfirmed: true,
                    idempotencyKey: null,
                );
                echo 'CREATED:'.$result->requestLink->pma_remittance_filing_id;
            } catch (Illuminate\Validation\ValidationException $exception) {
                echo 'VALIDATION_ERROR:'.implode(',', array_keys($exception->errors()));
            }
        PHP;

        $processOne = new Process(
            ['php', '-r', $submitScript, (string) $actor->id, (string) $filingOne->id, 'COGS-CONFLICT-2026-07'],
            base_path(),
            $this->approvedChildEnv(),
        );
        $processOne->setTimeout(20);

        $processTwo = new Process(
            ['php', '-r', $submitScript, (string) $actor->id, (string) $filingTwo->id, 'cogs-conflict-2026-07'],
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

        $link = CogsControlNumberRequestLink::query()->firstOrFail();

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            'CREATED:'.$link->pma_remittance_filing_id,
            'VALIDATION_ERROR:request_reference',
        ], $outcomes);

        $this->assertSame(1, CogsControlNumberRequestLink::query()->count());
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
