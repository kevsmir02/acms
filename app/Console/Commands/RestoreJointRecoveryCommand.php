<?php

namespace App\Console\Commands;

use App\Actions\MigrationRehearsal\RestoreAndVerifyJointRecovery;
use App\Support\Database\DatabaseTargetGuardException;
use Illuminate\Console\Command;

class RestoreJointRecoveryCommand extends Command
{
    protected $signature = 'acms:rehearsal-restore-recovery
        {--recovery= : Captured MigrationRecoveryRehearsal ID to restore and verify}
        {--synthetic : Confirm isolated synthetic recovery restoration mode}
        {--operator= : Authorized operator email or user ID}
        {--authorization-ref= : Explicit synthetic restore authorization reference}
        {--connection= : Optional guarded PostgreSQL connection name}';

    protected $description = 'Restore a joint PostgreSQL database and private object storage bundle in the isolated testing environment and verify all integrity invariants.';

    public function handle(RestoreAndVerifyJointRecovery $restoreAction): int
    {
        $rawId = $this->option('recovery');

        if (! is_string($rawId) || ! ctype_digit(trim($rawId)) || (int) trim($rawId) <= 0) {
            $this->error('A valid positive --recovery=<id> is required.');

            return self::FAILURE;
        }

        $operator = $this->option('operator');
        $authRef = $this->option('authorization-ref');
        $connection = $this->option('connection');

        try {
            $recovery = $restoreAction->execute(
                syntheticFlag: (bool) $this->option('synthetic'),
                recoveryRehearsalId: (int) trim($rawId),
                operatorIdentifier: is_string($operator) ? $operator : null,
                authorizationReference: is_string($authRef) ? $authRef : null,
                connection: is_string($connection) ? $connection : null,
            );
        } catch (DatabaseTargetGuardException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Joint recovery #%d (%s) %s in %d ms (proposed RTO limit: %ds, within_limit=%s)',
            $recovery->id,
            $recovery->recovery_key,
            $recovery->status->value,
            (int) $recovery->restore_duration_ms,
            $recovery->proposed_rto_limit_seconds,
            $recovery->within_proposed_rto ? 'true' : 'false',
        ));
        $this->line(sprintf(
            'Verification: counts=100%% (%s) | signed_totals=100%% (%s) | artifact_hashes=100%% (%s) | ownership_and_denials (%s)',
            $recovery->counts_match_100_percent ? 'PASS' : 'FAIL',
            $recovery->signed_totals_match_100_percent ? 'PASS' : 'FAIL',
            $recovery->artifact_hashes_match_100_percent ? 'PASS' : 'FAIL',
            $recovery->ownership_and_denials_verified ? 'PASS' : 'FAIL',
        ));

        return self::SUCCESS;
    }
}
