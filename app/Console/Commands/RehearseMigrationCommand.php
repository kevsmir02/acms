<?php

namespace App\Console\Commands;

use App\Actions\MigrationRehearsal\RunMigrationRehearsal;
use App\Enums\MigrationRehearsalMode;
use App\Support\MigrationRehearsal\MigrationRehearsalGuardException;
use Illuminate\Console\Command;

class RehearseMigrationCommand extends Command
{
    public const int EXIT_INTERRUPTED = 2;

    protected $signature = 'acms:rehearse-migration
        {--mode=clean : Rehearsal mode (clean|interrupted|resumed|unchanged_replay|changed_input_final_delta)}
        {--synthetic : Confirm isolated synthetic rehearsal mode (no live cutover)}
        {--operator= : Authorized migration operator email or user ID}
        {--election-custodian= : Authorized ballot archive custodian email or user ID}
        {--authorization-ref= : Explicit synthetic rehearsal authorization reference}
        {--manifest= : Optional approved synthetic legacy dataset manifest JSON path}
        {--media-manifest= : Optional approved synthetic legacy media manifest JSON path}
        {--historical-cogs-manifest= : Optional approved synthetic historical COGS manifest JSON path}
        {--election-archives-manifest= : Optional approved synthetic election archives manifest JSON path}
        {--resume-rehearsal= : Interrupted MigrationRehearsalRun ID to resume}
        {--interrupt-after= : Optional stage name to interrupt cleanly after}
        {--simulate-pre-write-abort : Abort cleanly before operational writes to prove pre-write rollback}
        {--connection= : Optional guarded PostgreSQL connection name}';

    protected $description = 'Orchestrate end-to-end H1–H7 conversion, private archive recovery, and complete manifest reconciliation in an isolated synthetic environment.';

    public function handle(RunMigrationRehearsal $runMigrationRehearsal): int
    {
        $rawMode = $this->option('mode');
        $mode = is_string($rawMode) ? MigrationRehearsalMode::tryFrom(trim($rawMode)) : null;

        if (! $mode instanceof MigrationRehearsalMode) {
            $this->error('Invalid --mode value. Allowed: '.implode(', ', MigrationRehearsalMode::values()));

            return self::FAILURE;
        }

        $resumeId = $this->parseNullablePositiveInt($this->option('resume-rehearsal'), '--resume-rehearsal');

        if ($resumeId === false) {
            return self::FAILURE;
        }

        $operator = $this->option('operator');
        $custodian = $this->option('election-custodian');
        $authRef = $this->option('authorization-ref');
        $manifest = $this->option('manifest');
        $mediaManifest = $this->option('media-manifest');
        $cogsManifest = $this->option('historical-cogs-manifest');
        $electionManifest = $this->option('election-archives-manifest');
        $interruptAfter = $this->option('interrupt-after');
        $connection = $this->option('connection');

        try {
            $result = $runMigrationRehearsal->execute(
                syntheticFlag: (bool) $this->option('synthetic'),
                mode: $mode,
                operatorIdentifier: is_string($operator) ? $operator : null,
                authorizationReference: is_string($authRef) ? $authRef : null,
                electionCustodianIdentifier: is_string($custodian) ? $custodian : null,
                manifestPath: is_string($manifest) ? $manifest : null,
                mediaManifestPath: is_string($mediaManifest) ? $mediaManifest : null,
                historicalCogsManifestPath: is_string($cogsManifest) ? $cogsManifest : null,
                electionArchivesManifestPath: is_string($electionManifest) ? $electionManifest : null,
                resumeRehearsalId: $resumeId,
                interruptAfterStage: is_string($interruptAfter) && trim($interruptAfter) !== '' ? trim($interruptAfter) : null,
                simulatePreWriteAbort: (bool) $this->option('simulate-pre-write-abort'),
                connection: is_string($connection) ? $connection : null,
            );
        } catch (MigrationRehearsalGuardException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $run = $result->run;

        $this->info(sprintf(
            'Migration rehearsal #%d (%s) %s [mode=%s, dataset=%s, synthetic=true, live_cutover=false]',
            $run->id,
            $run->rehearsal_key,
            $run->status->value,
            $run->run_mode->value,
            $run->dataset_id,
        ));
        $this->line(sprintf('Repair policy: %s | Reverse transfer: %s', $run->repair_policy_mode->value, $run->reverse_transfer_status->value));
        $this->line(sprintf('Checkpoint stage: %s', $run->checkpoint_stage ?? '(none)'));

        if ($result->rolledBackPreWrite) {
            $this->warn($run->failure_summary ?? 'Rolled back cleanly before operational writes.');

            return self::FAILURE;
        }

        if ($result->isInterrupted) {
            $this->warn(sprintf('Rehearsal #%d interrupted cleanly at "%s". Resume with --mode=resumed --resume-rehearsal=%d.', $run->id, (string) $run->checkpoint_stage, $run->id));

            return self::EXIT_INTERRUPTED;
        }

        $this->line(sprintf(
            'Manifest reconciliation: source=%d | operational=%d | restricted_archives=%d | approved_exclusions=%d | unresolved=%d | unaccounted=%d',
            $run->manifest_source_total_count,
            $run->manifest_operational_targets_count,
            $run->manifest_restricted_archives_count,
            $run->manifest_approved_exclusions_count,
            $run->manifest_unresolved_items_count,
            $run->manifest_unaccounted_count,
        ));
        $this->line('Authority holds: GATE-02 and GATE-06 remain active; no live cutover authorized.');

        return self::SUCCESS;
    }

    private function parseNullablePositiveInt(mixed $value, string $flag): int|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) && $value > 0) {
            return $value;
        }

        if (is_string($value) && ctype_digit(trim($value)) && (int) trim($value) > 0) {
            return (int) trim($value);
        }

        $this->error(sprintf('Invalid integer value for %s.', $flag));

        return false;
    }
}
