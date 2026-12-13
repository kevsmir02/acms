<?php

namespace App\Console\Commands;

use App\Actions\MigrationRehearsal\CaptureJointRecoveryBundle;
use App\Support\Database\DatabaseTargetGuardException;
use Illuminate\Console\Command;

class CaptureJointRecoveryCommand extends Command
{
    protected $signature = 'acms:rehearsal-capture-recovery
        {--rehearsal= : Completed MigrationRehearsalRun ID to snapshot}
        {--synthetic : Confirm isolated synthetic recovery rehearsal mode}
        {--operator= : Authorized operator email or user ID}
        {--authorization-ref= : Explicit synthetic recovery authorization reference}
        {--connection= : Optional guarded PostgreSQL connection name}';

    protected $description = 'Capture a checksummed joint PostgreSQL database and private object storage recovery bundle in the isolated testing environment.';

    public function handle(CaptureJointRecoveryBundle $captureAction): int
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
            $recovery = $captureAction->execute(
                syntheticFlag: (bool) $this->option('synthetic'),
                rehearsalRunId: (int) trim($rawId),
                operatorIdentifier: is_string($operator) ? $operator : null,
                authorizationReference: is_string($authRef) ? $authRef : null,
                connection: is_string($connection) ? $connection : null,
            );
        } catch (DatabaseTargetGuardException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Joint recovery bundle #%d (%s) captured in %d ms [objects=%d, bytes=%d]',
            $recovery->id,
            $recovery->recovery_key,
            $recovery->capture_duration_ms,
            $recovery->private_objects_count,
            $recovery->private_objects_total_bytes,
        ));
        $this->line(sprintf('Bundle manifest SHA-256: %s', $recovery->bundle_manifest_sha256));
        $this->line(sprintf('Database snapshot SHA-256: %s', $recovery->database_snapshot_sha256));

        return self::SUCCESS;
    }
}
