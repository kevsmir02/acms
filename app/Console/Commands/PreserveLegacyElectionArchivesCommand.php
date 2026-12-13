<?php

namespace App\Console\Commands;

use App\Actions\LegacyStaging\PreserveLegacyElectionArchives;
use App\Support\LegacyStaging\LegacyConversionGuardException;
use Illuminate\Console\Command;

class PreserveLegacyElectionArchivesCommand extends Command
{
    protected $signature = 'acms:preserve-legacy-election-archives
        {--batch= : Staged LegacyImportBatch ID to bind election archive provenance}
        {--manifest= : Optional authorized synthetic election archive manifest JSON path}
        {--synthetic : Confirm synthetic rehearsal restricted election archive preservation mode}
        {--operator= : Authorized ballot custodian sign-in email or user ID}
        {--authorization-ref= : Explicit synthetic election archive custody authorization reference}
        {--mapping-version= : Explicit mapping version identifier (default: election-archives-v1)}
        {--expected-sha256= : Optional expected batch source SHA-256 verification}
        {--connection= : Optional guarded PostgreSQL connection name}';

    protected $description = 'Preserve authorized synthetic historical Election rosters, candidates, counts, results, and sealed ballot evidence under restricted custody.';

    public function handle(PreserveLegacyElectionArchives $preserveArchives): int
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
            $result = $preserveArchives->execute(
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
            'Legacy election archive preservation run #%d %s (batch #%d, dataset=%s, mapping=%s, source_version=%s, synthetic=%s)',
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
            'Elections: total=%d | preserved=%d | reused=%d | absent_rosters=%d',
            $run->total_units_count,
            $result->preservedCount,
            $result->reusedCount,
            $result->absentRosterCount,
        ));
        $this->line(sprintf(
            'Forensic Evidence: unresolved_candidates=%d | repeated_groups=%d | sealed_ballots=%d',
            $result->unresolvedCandidateCount,
            $result->repeatedGroupCount,
            $result->sealedBallotCount,
        ));
        $this->line('Custody & Authority Holds: GATE-01 and GATE-06 remain active; named ballot disclosure, present roster substitution, and inferred certification remain prohibited.');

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
