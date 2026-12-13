<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacyMediaCategory;
use JsonException;

class LegacyMediaManifestGuard
{
    public function validateAndLoad(
        ?string $manifestPath,
        string $expectedDatasetId,
    ): ValidatedLegacyMediaManifest {
        $canonicalRoot = $this->resolveApprovedSyntheticRoot();
        $resolvedManifestPath = $this->resolveManifestPath($manifestPath, $canonicalRoot);
        $manifestDir = dirname($resolvedManifestPath);

        $rawContents = file_get_contents($resolvedManifestPath);

        if ($rawContents === false) {
            throw new LegacyConversionGuardException(
                'Legacy media recovery refused: unable to read synthetic media manifest file.',
            );
        }

        $manifestSha256 = hash('sha256', $rawContents);

        try {
            $decoded = json_decode($rawContents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new LegacyConversionGuardException(
                'Legacy media recovery refused: synthetic media manifest contains invalid JSON.',
            );
        }

        if (! is_array($decoded) || array_is_list($decoded)) {
            throw new LegacyConversionGuardException(
                'Legacy media recovery refused: synthetic media manifest root must be a JSON object.',
            );
        }

        if (($decoded['is_synthetic'] ?? null) !== true) {
            throw new LegacyConversionGuardException(
                'Legacy media recovery refused: media manifest must explicitly declare is_synthetic = true.',
            );
        }

        $datasetId = $this->requireNonEmptyString($decoded['dataset_id'] ?? null, 'dataset_id', 128);

        if (! str_starts_with($datasetId, 'synthetic-')) {
            throw new LegacyConversionGuardException(
                'Legacy media recovery refused: media manifest dataset_id must be a synthetic-* identifier.',
            );
        }

        if ($datasetId !== $expectedDatasetId) {
            throw new LegacyConversionGuardException(
                sprintf(
                    'Legacy media recovery refused: manifest dataset "%s" does not match batch dataset "%s".',
                    $datasetId,
                    $expectedDatasetId,
                ),
            );
        }

        $sourceLabel = $this->requireNonEmptyString($decoded['source_label'] ?? null, 'source_label', 255);
        $sourceVersion = $this->requireNonEmptyString($decoded['source_version'] ?? null, 'source_version', 64);

        $rawEntries = $decoded['entries'] ?? null;

        if (! is_array($rawEntries) || ! array_is_list($rawEntries) || $rawEntries === []) {
            throw new LegacyConversionGuardException(
                'Legacy media recovery refused: manifest must define a non-empty entries list.',
            );
        }

        $seenEntryKeys = [];
        $validatedEntries = [];

        foreach ($rawEntries as $index => $rawEntry) {
            if (! is_array($rawEntry) || array_is_list($rawEntry)) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy media recovery refused: entry %d must be a JSON object.', $index),
                );
            }

            $entryKey = $this->requireNonEmptyString($rawEntry['entry_key'] ?? null, sprintf('entries[%d].entry_key', $index), 256);

            if (isset($seenEntryKeys[$entryKey])) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy media recovery refused: duplicate entry_key "%s" in media manifest.', $entryKey),
                );
            }

            $seenEntryKeys[$entryKey] = true;

            $rawCategory = $rawEntry['category'] ?? null;
            $category = is_string($rawCategory) ? LegacyMediaCategory::tryFrom(trim($rawCategory)) : null;

            if ($category === null) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy media recovery refused: entry "%s" has unsupported media category.', $entryKey),
                );
            }

            $normalizedRelativePath = $this->normalizeRelativePath(
                $rawEntry['source_relative_path'] ?? null,
                $entryKey,
            );
            $resolvedAbsolutePath = $this->resolveMediaFileAbsolutePath(
                manifestDir: $manifestDir,
                canonicalRoot: $canonicalRoot,
                normalizedRelativePath: $normalizedRelativePath,
                entryKey: $entryKey,
            );

            $originalBasename = basename($normalizedRelativePath);

            if ($originalBasename === '' || $originalBasename === '.' || $originalBasename === '..') {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy media recovery refused: entry "%s" has invalid filename.', $entryKey),
                );
            }

            $expectedSha256 = $this->optionalSha256($rawEntry['expected_sha256'] ?? null, $entryKey);

            $validatedEntries[] = new ValidatedLegacyMediaEntry(
                entryKey: $entryKey,
                category: $category,
                sourceCollection: $this->optionalTrimmedString($rawEntry['source_collection'] ?? null, 128),
                sourceRecordRef: $this->optionalTrimmedString($rawEntry['source_record_ref'] ?? null, 128),
                sourceRelativePath: $normalizedRelativePath,
                resolvedAbsolutePath: $resolvedAbsolutePath,
                originalBasename: $originalBasename,
                normalizedBasename: strtolower($originalBasename),
                claimedOwnerLegacyRef: $this->optionalTrimmedString($rawEntry['claimed_owner_legacy_ref'] ?? null, 128),
                candidateCode: $this->optionalTrimmedString($rawEntry['candidate_code'] ?? null, 128),
                expectedSha256: $expectedSha256,
            );
        }

        return new ValidatedLegacyMediaManifest(
            datasetId: $datasetId,
            sourceLabel: $sourceLabel,
            sourceVersion: $sourceVersion,
            manifestPath: $resolvedManifestPath,
            manifestSha256: $manifestSha256,
            isSynthetic: true,
            entries: $validatedEntries,
        );
    }

    private function resolveApprovedSyntheticRoot(): string
    {
        $configuredRoot = config('acms.legacy_media.approved_synthetic_root');

        if (! is_string($configuredRoot) || trim($configuredRoot) === '') {
            throw new LegacyConversionGuardException(
                'Legacy media recovery refused: approved synthetic media root is not configured.',
            );
        }

        $canonicalRoot = realpath($configuredRoot);

        if ($canonicalRoot === false || ! is_dir($canonicalRoot)) {
            throw new LegacyConversionGuardException(
                'Legacy media recovery refused: approved synthetic media root directory does not exist.',
            );
        }

        return $canonicalRoot;
    }

    private function resolveManifestPath(?string $manifestPath, string $canonicalRoot): string
    {
        $candidatePath = $manifestPath !== null && trim($manifestPath) !== ''
            ? trim($manifestPath)
            : config('acms.legacy_media.default_synthetic_manifest');

        if (! is_string($candidatePath) || trim($candidatePath) === '') {
            throw new LegacyConversionGuardException(
                'Legacy media recovery refused: no synthetic media manifest path was provided.',
            );
        }

        if (! str_starts_with($candidatePath, DIRECTORY_SEPARATOR)) {
            $candidatePath = base_path($candidatePath);
        }

        $canonicalCandidate = realpath($candidatePath);

        if ($canonicalCandidate === false || ! is_file($canonicalCandidate) || ! is_readable($canonicalCandidate)) {
            throw new LegacyConversionGuardException(
                'Legacy media recovery refused: synthetic media manifest path does not exist or is not readable.',
            );
        }

        $rootPrefix = rtrim($canonicalRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        if (! str_starts_with($canonicalCandidate, $rootPrefix)) {
            throw new LegacyConversionGuardException(
                'Legacy media recovery refused: media manifest path is outside the approved synthetic media directory.',
            );
        }

        if (strtolower(pathinfo($canonicalCandidate, PATHINFO_EXTENSION)) !== 'json') {
            throw new LegacyConversionGuardException(
                'Legacy media recovery refused: synthetic media manifest must be a JSON file.',
            );
        }

        return $canonicalCandidate;
    }

    private function normalizeRelativePath(mixed $rawValue, string $entryKey): string
    {
        if (! is_string($rawValue)) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy media recovery refused: entry "%s" is missing source_relative_path.', $entryKey),
            );
        }

        if (str_contains($rawValue, "\0")) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy media recovery refused: entry "%s" contains invalid null byte in path.', $entryKey),
            );
        }

        $normalized = str_replace('\\', '/', trim($rawValue));

        if ($normalized === '' || strlen($normalized) > 512) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy media recovery refused: entry "%s" has an empty or overly long path.', $entryKey),
            );
        }

        if (str_starts_with($normalized, '/') || preg_match('/^[A-Za-z]:/', $normalized) === 1) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy media recovery refused: entry "%s" must use a relative path inside the synthetic media root.', $entryKey),
            );
        }

        $segments = explode('/', $normalized);
        $cleanSegments = [];

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.') {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy media recovery refused: entry "%s" contains an invalid path segment.', $entryKey),
                );
            }

            if ($segment === '..') {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy media recovery refused: entry "%s" attempts directory traversal outside the approved media root.', $entryKey),
                );
            }

            $cleanSegments[] = $segment;
        }

        return implode('/', $cleanSegments);
    }

    private function resolveMediaFileAbsolutePath(
        string $manifestDir,
        string $canonicalRoot,
        string $normalizedRelativePath,
        string $entryKey,
    ): string {
        $candidatePath = $manifestDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $normalizedRelativePath);
        $rootPrefix = rtrim($canonicalRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        if (file_exists($candidatePath) || is_link($candidatePath)) {
            $canonicalFile = realpath($candidatePath);

            if ($canonicalFile === false || ! str_starts_with($canonicalFile, $rootPrefix)) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy media recovery refused: entry "%s" resolves outside the approved synthetic media root.', $entryKey),
                );
            }

            return $canonicalFile;
        }

        $manifestDirPrefix = rtrim($manifestDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        if (! str_starts_with($manifestDirPrefix, $rootPrefix)) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy media recovery refused: entry "%s" parent directory is outside the approved synthetic media root.', $entryKey),
            );
        }

        return $candidatePath;
    }

    private function requireNonEmptyString(mixed $value, string $field, int $maxLength): string
    {
        if (! is_string($value) || trim($value) === '' || strlen(trim($value)) > $maxLength) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy media recovery refused: manifest field "%s" must be a non-empty string up to %d characters.', $field, $maxLength),
            );
        }

        return trim($value);
    }

    private function optionalTrimmedString(mixed $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        return substr($trimmed, 0, $maxLength);
    }

    private function optionalSha256(mixed $value, string $entryKey): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy media recovery refused: entry "%s" has a non-string expected_sha256.', $entryKey),
            );
        }

        $trimmed = strtolower(trim($value));

        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^[0-9a-f]{64}$/', $trimmed) !== 1) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy media recovery refused: entry "%s" expected_sha256 must be a 64-character hex digest.', $entryKey),
            );
        }

        return $trimmed;
    }
}
