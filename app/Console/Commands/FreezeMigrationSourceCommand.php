<?php

namespace App\Console\Commands;

use App\Actions\MigrationRehearsal\FreezeMigrationSource;
use App\Support\MigrationRehearsal\MigrationRehearsalGuardException;
use Illuminate\Console\Command;

class FreezeMigrationSourceCommand extends Command
{
    protected $signature = 'acms:freeze-migration-source
        {--rehearsal= : Completed MigrationRehearsalRun ID whose staged snapshot will be frozen}
        {--synthetic : Confirm synthetic rehearsal mode}
        {--operator= : Authorized operator email or user ID}
        {--authorization-ref= : Explicit synthetic freeze authorization reference}
        {--connection= : Optional guarded PostgreSQL connection name}';

    protected $description = 'Freeze a synthetic migration source snapshot with a cryptographic digest before applying a single final delta.';

    public function handle(FreezeMigrationSource $freezeMigrationSource): int
    {
        $rawId = $this->option('rehearsal');

        if (! is_string($rawId) || ! ctype_digit(trim($rawId)) || (int) trim($rawId) <= 0) {
            $this->error('A valid positive --rehearsal=<id> is required.');

            return self::FAILURE;
        }

        $operator = $this->option('operator');
        $authRef = $this->option('authorization-ref');
        $connection = $this->option('connection');

        try {
            $freeze = $freezeMigrationSource->execute(
                syntheticFlag: (bool) $this->option('synthetic'),
                rehearsalRunId: (int) trim($rawId),
                operatorIdentifier: is_string($operator) ? $operator : null,
                authorizationReference: is_string($authRef) ? $authRef : null,
                connection: is_string($connection) ? $connection : null,
            );
        } catch (MigrationRehearsalGuardException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Source frozen for dataset "%s" (batch #%d, frozen_at=%s)',
            $freeze->dataset_id,
            $freeze->frozen_batch_id,
            $freeze->frozen_at->toIso8601String(),
        ));
        $this->line(sprintf('Frozen source SHA-256: %s', $freeze->frozen_source_sha256));
        $this->line(sprintf('Freeze digest SHA-256: %s', $freeze->freeze_digest_sha256));
        $this->line('Post-freeze unapproved mutations are now blocked; a single final delta may be applied once.');

        return self::SUCCESS;
    }
}
