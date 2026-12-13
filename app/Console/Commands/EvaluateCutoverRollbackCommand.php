<?php

namespace App\Console\Commands;

use App\Actions\MigrationRehearsal\EvaluateCutoverRollbackPolicy;
use App\Support\MigrationRehearsal\MigrationRehearsalGuardException;
use Illuminate\Console\Command;

class EvaluateCutoverRollbackCommand extends Command
{
    protected $signature = 'acms:rehearsal-evaluate-rollback
        {--rehearsal= : MigrationRehearsalRun ID to evaluate}
        {--action=rollback : Policy action to evaluate (rollback|reverse_transfer)}
        {--synthetic : Confirm synthetic rehearsal mode}
        {--operator= : Authorized operator email or user ID}
        {--connection= : Optional guarded PostgreSQL connection name}';

    protected $description = 'Evaluate pre-write rollback, post-write forward-repair default, and GATE-02/GATE-06 reverse-transfer holds for a migration rehearsal.';

    public function handle(EvaluateCutoverRollbackPolicy $evaluator): int
    {
        $rawId = $this->option('rehearsal');

        if (! is_string($rawId) || ! ctype_digit(trim($rawId)) || (int) trim($rawId) <= 0) {
            $this->error('A valid positive --rehearsal=<id> is required.');

            return self::FAILURE;
        }

        $action = $this->option('action');
        $operator = $this->option('operator');
        $connection = $this->option('connection');

        try {
            $result = $evaluator->execute(
                syntheticFlag: (bool) $this->option('synthetic'),
                rehearsalRunId: (int) trim($rawId),
                action: is_string($action) ? $action : 'rollback',
                operatorIdentifier: is_string($operator) ? $operator : null,
                connection: is_string($connection) ? $connection : null,
            );
        } catch (MigrationRehearsalGuardException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line(sprintf('[%s] %s', $result->decisionCode, $result->message));

        return $result->allowed ? self::SUCCESS : self::FAILURE;
    }
}
