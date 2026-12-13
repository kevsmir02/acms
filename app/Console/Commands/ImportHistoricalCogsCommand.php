<?php

namespace App\Console\Commands;

use App\Actions\Certificates\ImportHistoricalCogsEvidence;
use App\Support\Certificates\HistoricalCogsImportGuardException;
use Illuminate\Console\Command;

class ImportHistoricalCogsCommand extends Command
{
    public const int EXIT_INTERRUPTED = 2;

    protected $signature = 'acms:import-historical-cogs
        {manifest? : Path to an approved synthetic historical COGS manifest JSON}
        {--synthetic : Confirm synthetic rehearsal historical COGS import mode}
        {--operator= : Authorized operator sign-in email or user ID}
        {--authorization-ref= : Explicit synthetic import authorization reference}
        {--mapping-version= : Explicit mapping version identifier (default: historical-cogs-v1)}
        {--expected-sha256= : Optional expected manifest SHA-256 verification}
        {--max-records= : Optional maximum new records to import before interrupting resumably}
        {--connection= : Optional guarded PostgreSQL connection name}';

    protected $description = 'Import historical COGS certificates, control metadata, send logs, and preserved originals with replay-safe provenance.';

    public function handle(ImportHistoricalCogsEvidence $importHistoricalCogs): int
    {
        $maxRecords = $this->parseNullablePositiveInt($this->option('max-records'), '--max-records');

        if ($maxRecords === false) {
            return self::FAILURE;
        }

        $manifestArgument = $this->argument('manifest');
        $operatorOption = $this->option('operator');
        $authRefOption = $this->option('authorization-ref');
        $mappingVersionOption = $this->option('mapping-version');
        $expectedShaOption = $this->option('expected-sha256');
        $connectionOption = $this->option('connection');

        try {
            $result = $importHistoricalCogs->execute(
                syntheticFlag: (bool) $this->option('synthetic'),
                manifestPath: is_string($manifestArgument) ? $manifestArgument : null,
                operatorIdentifier: is_string($operatorOption) ? $operatorOption : null,
                authorizationReference: is_string($authRefOption) ? $authRefOption : null,
                mappingVersion: is_string($mappingVersionOption) ? $mappingVersionOption : null,
                expectedSha256: is_string($expectedShaOption) ? $expectedShaOption : null,
                maxRecords: $maxRecords,
                connection: is_string($connectionOption) ? $connectionOption : null,
            );
        } catch (HistoricalCogsImportGuardException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $run = $result->run;

        $this->info(sprintf(
            'Historical COGS import run #%d %s (dataset=%s, mapping=%s, synthetic=%s)',
            $run->id,
            $run->status->value,
            $run->dataset_id,
            $run->mapping_version,
            $run->is_synthetic ? 'true' : 'false',
        ));
        $this->line(sprintf('Authorization ref: %s (synthetic rehearsal — confers no production authority)', $run->authorization_reference));
        $this->line(sprintf('Manifest SHA-256: %s', $run->manifest_sha256));
        $this->line(sprintf(
            'Records: total=%d | imported=%d | unchanged=%d | issued_original=%d | missing_document=%d | conflicting_number=%d | communication_only=%d | failed=%d',
            $run->total_records_count,
            $run->imported_count,
            $run->unchanged_count,
            $run->issued_original_count,
            $run->missing_document_count,
            $run->conflicting_number_count,
            $run->communication_only_count,
            $run->failed_count,
        ));
        $this->line('Member Portal historical visibility: held pending GATE-06 policy approval.');

        if ($result->isInterrupted) {
            $this->warn(sprintf('Run #%d interrupted resumably after importing %d record(s). Re-run the same manifest to continue idempotently.', $run->id, $result->processedInThisInvocation));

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
