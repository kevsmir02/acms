<?php

namespace App\Console\Commands;

use App\Actions\LegacyStaging\RecoverLegacyMedia;
use App\Enums\LegacyMediaCategory;
use App\Enums\LegacyMediaDisposition;
use App\Support\LegacyStaging\LegacyConversionGuardException;
use Illuminate\Console\Command;

class RecoverLegacyMediaCommand extends Command
{
    protected $signature = 'acms:recover-legacy-media
        {--batch= : Staged LegacyImportBatch ID to bind recovered media provenance}
        {--manifest= : Optional authorized synthetic media manifest JSON path}
        {--synthetic : Confirm synthetic rehearsal private legacy media recovery mode}
        {--operator= : Authorized operator sign-in email or user ID}
        {--authorization-ref= : Explicit synthetic media recovery authorization reference}
        {--mapping-version= : Explicit mapping version identifier (default: media-v1)}
        {--expected-sha256= : Optional expected batch source SHA-256 verification}
        {--connection= : Optional guarded PostgreSQL connection name}';

    protected $description = 'Recover authorized synthetic legacy proofs, portraits, and candidate media into private storage with owner, integrity, and version provenance.';

    public function handle(RecoverLegacyMedia $recoverLegacyMedia): int
    {
        $batchId = $this->parseNullablePositiveInt($this->option('batch'), '--batch');

        if ($batchId === false) {
            return self::FAILURE;
        }

        $manifestOption = $this->option('manifest');
        $operatorOption = $this->option('operator');
        $authRefOption = $this->option('authorization-ref');
        $mappingVersionOption = $this->option('mapping-version');
        $expectedShaOption = $this->option('expected-sha256');
        $connectionOption = $this->option('connection');

        try {
            $result = $recoverLegacyMedia->execute(
                syntheticFlag: (bool) $this->option('synthetic'),
                batchId: $batchId,
                operatorIdentifier: is_string($operatorOption) ? $operatorOption : null,
                authorizationReference: is_string($authRefOption) ? $authRefOption : null,
                manifestPath: is_string($manifestOption) ? $manifestOption : null,
                mappingVersion: is_string($mappingVersionOption) ? $mappingVersionOption : null,
                expectedSha256: is_string($expectedShaOption) ? $expectedShaOption : null,
                connection: is_string($connectionOption) ? $connectionOption : null,
            );
        } catch (LegacyConversionGuardException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $run = $result->run;
        $batch = $result->batch;
        $manifest = $result->manifest;

        $this->info(sprintf(
            'Legacy media recovery run #%d %s (batch #%d, dataset=%s, mapping=%s, source_version=%s, synthetic=%s)',
            $run->id,
            $run->status->value,
            $batch->id,
            $batch->dataset_id,
            $run->mapping_version,
            $manifest->sourceVersion,
            $run->is_synthetic ? 'true' : 'false',
        ));
        $this->line(sprintf('Authorization ref: %s (synthetic rehearsal — confers no production authority)', $run->authorization_reference));
        $this->line(sprintf('Manifest SHA-256: %s', $manifest->manifestSha256));
        $this->line(sprintf(
            'Units: total=%d | archived_recovered=%d | reused=%d | held_restricted=%d | rejected_corrupt=%d',
            $run->total_units_count,
            $run->converted_units_count,
            $run->reused_units_count,
            $run->held_units_count,
            $run->failed_units_count,
        ));

        $dispositionParts = [];

        foreach (LegacyMediaDisposition::cases() as $disposition) {
            $dispositionParts[] = sprintf(
                '%s=%d',
                $disposition->value,
                $result->dispositionCounts[$disposition->value] ?? 0,
            );
        }

        $categoryParts = [];

        foreach (LegacyMediaCategory::cases() as $category) {
            $categoryParts[] = sprintf(
                '%s=%d',
                $category->value,
                $result->categoryCounts[$category->value] ?? 0,
            );
        }

        $this->line('Dispositions: '.implode(' | ', $dispositionParts));
        $this->line('Categories: '.implode(' | ', $categoryParts));
        $this->line(sprintf(
            'Historical read-only GIFs recovered: %d | Same-basename versioned entries (v2+): %d',
            $result->historicalGifCount,
            $result->versionedBasenameCollisionsCount,
        ));
        $this->line('Production migration readiness: not_ready (synthetic media recovery confers no production authority; external gates remain unsigned)');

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
