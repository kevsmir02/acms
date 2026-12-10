<?php

namespace App\Console\Commands;

use App\Actions\LegacyStaging\StageLegacyDataset;
use App\Support\LegacyStaging\LegacyStagingGuardException;
use Illuminate\Console\Command;

class StageLegacyDatasetCommand extends Command
{
    protected $signature = 'acms:stage-legacy-dataset
        {manifest? : Path to an approved synthetic legacy fixture manifest JSON file}
        {--dataset= : Expected dataset_id to verify against the manifest}
        {--synthetic : Confirm synthetic legacy staging rehearsal mode}
        {--connection= : Optional guarded PostgreSQL connection name}';

    protected $description = 'Stage an approved synthetic legacy-shaped dataset into dedicated staging tables without mutating operational records.';

    public function handle(StageLegacyDataset $stageLegacyDataset): int
    {
        $manifestArgument = $this->argument('manifest');
        $datasetOption = $this->option('dataset');
        $connectionOption = $this->option('connection');

        try {
            $result = $stageLegacyDataset->execute(
                syntheticFlag: (bool) $this->option('synthetic'),
                manifestPath: is_string($manifestArgument) ? $manifestArgument : null,
                expectedDatasetId: is_string($datasetOption) ? $datasetOption : null,
                connection: is_string($connectionOption) ? $connectionOption : null,
            );
        } catch (LegacyStagingGuardException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $batch = $result->batch;

        $this->info(sprintf('Dataset staged: %s (batch #%d, synthetic=%s)', $batch->dataset_id, $batch->id, $batch->is_synthetic ? 'true' : 'false'));
        $this->line(sprintf('Source SHA-256: %s', $batch->source_sha256));
        $this->line(sprintf('Staging completeness: %d / %d (100%% staged)', $batch->staged_record_count, $batch->source_record_count));
        $this->line(sprintf(
            'Converted: %d / %d (Stage-only — no operational conversion executed) [unconverted=%d, blocked_by_discrepancy=%d]',
            $result->convertedRecordCount,
            $batch->staged_record_count,
            $result->unconvertedRecordCount,
            $result->blockedRecordCount,
        ));
        $this->line(sprintf(
            'Production migration readiness: %s (synthetic dataset; stage-only rehearsal)',
            $result->productionMigrationReadiness->value,
        ));
        $this->line(sprintf(
            'Discrepancies detected: %d | Identity candidates: %d',
            $result->totalDiscrepancyCount,
            $result->identityCandidateCount,
        ));

        foreach ($result->controlTotals as $controlTotal) {
            $this->line(sprintf(
                '  [%s | status=%s] count=%d exact_total=%s',
                $controlTotal->collection->value,
                $controlTotal->recordedStatus ?? 'NONE',
                $controlTotal->recordCount,
                $controlTotal->totalAmount?->toDecimalString() ?? 'N/A',
            ));
        }

        foreach ($result->discrepancyCountsByCode as $code => $count) {
            $this->line(sprintf('  [discrepancy=%s] count=%d', $code, $count));
        }

        return self::SUCCESS;
    }
}
