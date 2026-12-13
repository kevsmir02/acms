<?php

namespace App\Console\Commands;

use App\Actions\LegacyStaging\ConvertLegacyObligations;
use App\Enums\ObligationProvenanceSource;
use App\Models\Obligation;
use App\Support\LegacyStaging\LegacyConversionGuardException;
use App\Support\Money\MoneyTotal;
use Illuminate\Console\Command;

class ConvertLegacyObligationsCommand extends Command
{
    public const int EXIT_INTERRUPTED = 2;

    protected $signature = 'acms:convert-legacy-obligations
        {--batch= : Staged LegacyImportBatch ID to convert}
        {--resume-run= : Interrupted LegacyConversionRun ID to resume}
        {--synthetic : Confirm synthetic rehearsal operational conversion mode}
        {--operator= : Authorized operator sign-in email or user ID}
        {--authorization-ref= : Explicit synthetic conversion authorization reference}
        {--mapping-version= : Explicit mapping version identifier (default: obligations-v1)}
        {--expected-sha256= : Optional expected batch source SHA-256 verification}
        {--max-units= : Optional maximum units to commit before interrupting resumably}
        {--connection= : Optional guarded PostgreSQL connection name}';

    protected $description = 'Convert approved staged obligations and signed historical balances into operational Obligations resumably.';

    public function handle(ConvertLegacyObligations $convertLegacyObligations): int
    {
        $batchId = $this->parseNullablePositiveInt($this->option('batch'), '--batch');

        if ($batchId === false) {
            return self::FAILURE;
        }

        $resumeRunId = $this->parseNullablePositiveInt($this->option('resume-run'), '--resume-run');

        if ($resumeRunId === false) {
            return self::FAILURE;
        }

        $maxUnits = $this->parseNullablePositiveInt($this->option('max-units'), '--max-units');

        if ($maxUnits === false) {
            return self::FAILURE;
        }

        $operatorOption = $this->option('operator');
        $authRefOption = $this->option('authorization-ref');
        $mappingVersionOption = $this->option('mapping-version');
        $expectedShaOption = $this->option('expected-sha256');
        $connectionOption = $this->option('connection');

        try {
            $result = $convertLegacyObligations->execute(
                syntheticFlag: (bool) $this->option('synthetic'),
                batchId: $batchId,
                resumeRunId: $resumeRunId,
                operatorIdentifier: is_string($operatorOption) ? $operatorOption : null,
                authorizationReference: is_string($authRefOption) ? $authRefOption : null,
                mappingVersion: is_string($mappingVersionOption) ? $mappingVersionOption : null,
                expectedSha256: is_string($expectedShaOption) ? $expectedShaOption : null,
                maxUnits: $maxUnits,
                connection: is_string($connectionOption) ? $connectionOption : null,
            );
        } catch (LegacyConversionGuardException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $run = $result->run;
        $batch = $result->batch;
        $connectionName = $batch->getConnectionName();

        $this->info(sprintf(
            'Obligation conversion run #%d %s (batch #%d, dataset=%s, mapping=%s, synthetic=%s)',
            $run->id,
            $run->status->value,
            $batch->id,
            $batch->dataset_id,
            $run->mapping_version,
            $run->is_synthetic ? 'true' : 'false',
        ));
        $this->line(sprintf('Authorization ref: %s (synthetic rehearsal — confers no production authority)', $run->authorization_reference));
        $this->line(sprintf('Source SHA-256: %s', $run->source_sha256));
        $this->line(sprintf('Input snapshot SHA-256: %s', $run->input_snapshot_sha256));
        $this->line(sprintf('Dispositions snapshot SHA-256: %s', $run->dispositions_snapshot_sha256));
        $this->line(sprintf(
            'Units: total=%d | converted=%d | reused=%d | held=%d | excluded=%d | failed=%d | resumed=%d',
            $run->total_units_count,
            $run->converted_units_count,
            $run->reused_units_count,
            $run->held_units_count,
            $run->excluded_units_count,
            $run->failed_units_count,
            $run->resumed_count,
        ));
        $this->line(sprintf('Last processed cursor: %s', $run->last_processed_cursor ?? '(none)'));

        $obligations = Obligation::on($connectionName)
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->get(['provenance_source', 'amount_owed', 'assigned_date_unknown']);

        $subtotalParts = [];

        foreach (ObligationProvenanceSource::cases() as $source) {
            $matching = $obligations->filter(
                static fn (Obligation $obligation): bool => $obligation->provenance_source === $source,
            );
            $total = MoneyTotal::sum($matching->map(static fn (Obligation $obligation) => $obligation->amount_owed));
            $undatedCount = $matching->where('assigned_date_unknown', true)->count();
            $subtotalParts[] = sprintf(
                '%s=%d (PHP %s, undated=%d)',
                $source->value,
                $matching->count(),
                $total->toDecimalString(),
                $undatedCount,
            );
        }

        $this->line('Source subtotals: '.implode(' | ', $subtotalParts));
        $this->line('Settlement invariant: positive legacy paid fields created 0 confirmed payments or allocations');
        $this->line('Production migration readiness: not_ready (synthetic conversion confers no production authority; external gates remain unsigned)');

        if ($result->isInterrupted) {
            $this->warn(sprintf('Run #%d interrupted resumably. Resume with --resume-run=%d.', $run->id, $run->id));

            return self::EXIT_INTERRUPTED;
        }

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
