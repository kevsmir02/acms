<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacySourceCollection;
use App\Support\Database\DatabaseTargetGuard;
use JsonException;

class LegacyStagingSafetyGuard
{
    public function __construct(
        private readonly DatabaseTargetGuard $databaseTargetGuard,
    ) {}

    /**
     * @return array{connection: string, manifest: ValidatedLegacyManifest}
     */
    public function validateAndLoad(
        bool $syntheticFlag,
        ?string $manifestPath = null,
        ?string $expectedDatasetId = null,
        ?string $connection = null,
    ): array {
        if (! $syntheticFlag) {
            throw new LegacyStagingGuardException(
                'Legacy staging refused: Batch 2 staging is restricted to approved synthetic fixtures and requires --synthetic alongside server-side guard approval.',
            );
        }

        $connectionName = $this->databaseTargetGuard->assertSafeForSyntheticLegacyStaging(
            connection: $connection,
            exceptionClass: LegacyStagingGuardException::class,
        );

        $resolvedPath = $this->resolveApprovedSyntheticManifestPath($manifestPath);
        $manifest = $this->loadAndValidateManifest($resolvedPath, $expectedDatasetId);

        return [
            'connection' => $connectionName,
            'manifest' => $manifest,
        ];
    }

    private function resolveApprovedSyntheticManifestPath(?string $manifestPath): string
    {
        $configuredRoot = config('acms.legacy_staging.approved_synthetic_root');

        if (! is_string($configuredRoot) || trim($configuredRoot) === '') {
            throw new LegacyStagingGuardException(
                'Legacy staging refused: approved synthetic fixture root is not configured.',
            );
        }

        $canonicalRoot = realpath($configuredRoot);

        if ($canonicalRoot === false || ! is_dir($canonicalRoot)) {
            throw new LegacyStagingGuardException(
                'Legacy staging refused: approved synthetic fixture root directory does not exist.',
            );
        }

        $candidatePath = $manifestPath !== null && trim($manifestPath) !== ''
            ? $manifestPath
            : config('acms.legacy_staging.default_synthetic_manifest');

        if (! is_string($candidatePath) || trim($candidatePath) === '') {
            throw new LegacyStagingGuardException(
                'Legacy staging refused: no synthetic manifest path was provided.',
            );
        }

        if (! str_starts_with($candidatePath, DIRECTORY_SEPARATOR)) {
            $candidatePath = base_path($candidatePath);
        }

        $canonicalCandidate = realpath($candidatePath);

        if ($canonicalCandidate === false || ! is_file($canonicalCandidate) || ! is_readable($canonicalCandidate)) {
            throw new LegacyStagingGuardException(
                'Legacy staging refused: synthetic manifest path does not exist or is not readable.',
            );
        }

        $rootPrefix = rtrim($canonicalRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        if (! str_starts_with($canonicalCandidate, $rootPrefix)) {
            throw new LegacyStagingGuardException(
                'Legacy staging refused: manifest path is outside the approved synthetic fixture directory.',
            );
        }

        if (strtolower(pathinfo($canonicalCandidate, PATHINFO_EXTENSION)) !== 'json') {
            throw new LegacyStagingGuardException(
                'Legacy staging refused: synthetic manifest must be a JSON file.',
            );
        }

        return $canonicalCandidate;
    }

    private function loadAndValidateManifest(string $resolvedPath, ?string $expectedDatasetId): ValidatedLegacyManifest
    {
        $rawContents = file_get_contents($resolvedPath);

        if ($rawContents === false) {
            throw new LegacyStagingGuardException(
                'Legacy staging refused: unable to read synthetic manifest file.',
            );
        }

        $sourceSha256 = hash('sha256', $rawContents);

        try {
            $decoded = json_decode($rawContents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new LegacyStagingGuardException(
                'Legacy staging refused: synthetic manifest contains invalid JSON.',
            );
        }

        if (! is_array($decoded)) {
            throw new LegacyStagingGuardException(
                'Legacy staging refused: synthetic manifest root must be a JSON object.',
            );
        }

        if (($decoded['is_synthetic'] ?? null) !== true) {
            throw new LegacyStagingGuardException(
                'Legacy staging refused: manifest must explicitly declare is_synthetic = true.',
            );
        }

        $datasetId = $decoded['dataset_id'] ?? null;

        if (! is_string($datasetId) || trim($datasetId) === '' || ! str_starts_with(trim($datasetId), 'synthetic-')) {
            throw new LegacyStagingGuardException(
                'Legacy staging refused: manifest dataset_id must be a non-empty synthetic-* identifier.',
            );
        }

        $datasetId = trim($datasetId);

        if ($expectedDatasetId !== null && trim($expectedDatasetId) !== '' && trim($expectedDatasetId) !== $datasetId) {
            throw new LegacyStagingGuardException(
                sprintf(
                    'Legacy staging refused: requested dataset "%s" does not match manifest dataset "%s".',
                    trim($expectedDatasetId),
                    $datasetId,
                ),
            );
        }

        $sourceLabel = $decoded['source_label'] ?? null;

        if (! is_string($sourceLabel) || trim($sourceLabel) === '') {
            throw new LegacyStagingGuardException(
                'Legacy staging refused: manifest must define a non-empty source_label.',
            );
        }

        $rawCollections = $decoded['collections'] ?? null;

        if (! is_array($rawCollections)) {
            throw new LegacyStagingGuardException(
                'Legacy staging refused: manifest must define a collections object.',
            );
        }

        $allowedCollections = LegacySourceCollection::values();
        $validatedCollections = [];
        $totalSourceRecords = 0;

        foreach ($allowedCollections as $collectionName) {
            $validatedCollections[$collectionName] = [];
        }

        foreach ($rawCollections as $collectionName => $rows) {
            if (! is_string($collectionName) || ! in_array($collectionName, $allowedCollections, true)) {
                throw new LegacyStagingGuardException(
                    sprintf('Legacy staging refused: unsupported legacy source collection "%s".', (string) $collectionName),
                );
            }

            if (! is_array($rows) || ! array_is_list($rows)) {
                throw new LegacyStagingGuardException(
                    sprintf('Legacy staging refused: collection "%s" must be a list of record objects.', $collectionName),
                );
            }

            $normalizedRows = [];
            $seenRecordRefs = [];

            foreach ($rows as $rowIndex => $row) {
                if (! is_array($row) || array_is_list($row)) {
                    throw new LegacyStagingGuardException(
                        sprintf('Legacy staging refused: collection "%s" row %d must be a JSON object.', $collectionName, $rowIndex),
                    );
                }

                $rawRef = $row['id'] ?? $row['record_ref'] ?? $row['legacy_source_record_ref'] ?? null;
                $recordRef = is_int($rawRef)
                    ? (string) $rawRef
                    : (is_string($rawRef) && trim($rawRef) !== '' ? trim($rawRef) : null);

                if ($recordRef === null) {
                    throw new LegacyStagingGuardException(
                        sprintf('Legacy staging refused: collection "%s" row %d is missing a valid record reference (id).', $collectionName, $rowIndex),
                    );
                }

                if (isset($seenRecordRefs[$recordRef])) {
                    throw new LegacyStagingGuardException(
                        sprintf('Legacy staging refused: duplicate record reference "%s" within collection "%s".', $recordRef, $collectionName),
                    );
                }

                $seenRecordRefs[$recordRef] = true;

                /** @var array<string, mixed> $row */
                $normalizedRows[] = $row;
                $totalSourceRecords++;
            }

            $validatedCollections[$collectionName] = $normalizedRows;
        }

        return new ValidatedLegacyManifest(
            datasetId: $datasetId,
            sourceLabel: trim($sourceLabel),
            sourceSha256: $sourceSha256,
            isSynthetic: true,
            collections: $validatedCollections,
            totalSourceRecords: $totalSourceRecords,
        );
    }
}
