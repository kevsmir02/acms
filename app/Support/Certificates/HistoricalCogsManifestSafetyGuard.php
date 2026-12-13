<?php

namespace App\Support\Certificates;

use App\Models\HistoricalCogsRecord;
use App\Models\User;
use App\Support\Database\DatabaseTargetGuard;
use App\Support\LegacyStaging\LegacyPayloadSanitizer;
use Illuminate\Support\Facades\Gate;
use JsonException;

class HistoricalCogsManifestSafetyGuard
{
    public const string DEFAULT_MAPPING_VERSION = 'historical-cogs-v1';

    /** @var list<string> */
    public const array SUPPORTED_MAPPING_VERSIONS = [
        self::DEFAULT_MAPPING_VERSION,
    ];

    public function __construct(
        private readonly DatabaseTargetGuard $databaseTargetGuard,
    ) {}

    /**
     * @return array{
     *     connection: string,
     *     operator: User,
     *     authorizationReference: string,
     *     mappingVersion: string,
     *     manifest: ValidatedHistoricalCogsManifest,
     * }
     */
    public function validateAndLoad(
        bool $syntheticFlag,
        ?string $manifestPath,
        ?string $operatorIdentifier,
        ?string $authorizationReference,
        ?string $mappingVersion = null,
        ?string $expectedSha256 = null,
        ?string $connection = null,
    ): array {
        if (! $syntheticFlag) {
            throw new HistoricalCogsImportGuardException(
                'Historical COGS import refused: import is restricted to approved synthetic rehearsal manifests and requires --synthetic.',
            );
        }

        $connectionName = $this->databaseTargetGuard->assertSafeForSyntheticLegacyStaging(
            connection: $connection,
            exceptionClass: HistoricalCogsImportGuardException::class,
        );

        $normalizedAuthRef = $authorizationReference !== null ? trim($authorizationReference) : '';

        if ($normalizedAuthRef === '' || strlen($normalizedAuthRef) > 128) {
            throw new HistoricalCogsImportGuardException(
                'Historical COGS import refused: a non-blank --authorization-ref (up to 128 characters) is required.',
            );
        }

        $operator = $this->resolveOperator($connectionName, $operatorIdentifier);

        if (! Gate::forUser($operator)->allows('import', HistoricalCogsRecord::class)) {
            throw new HistoricalCogsImportGuardException(
                sprintf(
                    'Historical COGS import refused: operator "%s" lacks activated migration import authority.',
                    $operator->email,
                ),
            );
        }

        $effectiveMappingVersion = ($mappingVersion !== null && trim($mappingVersion) !== '')
            ? trim($mappingVersion)
            : self::DEFAULT_MAPPING_VERSION;

        if (! in_array($effectiveMappingVersion, self::SUPPORTED_MAPPING_VERSIONS, true)) {
            throw new HistoricalCogsImportGuardException(
                sprintf('Historical COGS import refused: unsupported mapping version "%s".', $effectiveMappingVersion),
            );
        }

        [$canonicalRoot, $resolvedManifestPath] = $this->resolveApprovedManifestPath($manifestPath);
        $manifest = $this->parseAndValidateManifest($canonicalRoot, $resolvedManifestPath, $expectedSha256);

        return [
            'connection' => $connectionName,
            'operator' => $operator,
            'authorizationReference' => $normalizedAuthRef,
            'mappingVersion' => $effectiveMappingVersion,
            'manifest' => $manifest,
        ];
    }

    private function resolveOperator(string $connectionName, ?string $operatorIdentifier): User
    {
        $normalized = $operatorIdentifier !== null ? trim($operatorIdentifier) : '';

        if ($normalized === '') {
            throw new HistoricalCogsImportGuardException(
                'Historical COGS import refused: an authorized --operator email or user ID is required.',
            );
        }

        $operator = ctype_digit($normalized)
            ? User::on($connectionName)->find((int) $normalized)
            : User::on($connectionName)->whereRaw('LOWER(email) = ?', [strtolower($normalized)])->first();

        if (! $operator instanceof User) {
            throw new HistoricalCogsImportGuardException(
                sprintf('Historical COGS import refused: operator "%s" was not found.', $normalized),
            );
        }

        return $operator;
    }

    /** @return array{0: string, 1: string} */
    private function resolveApprovedManifestPath(?string $manifestPath): array
    {
        $configuredRoot = config('acms.historical_cogs.approved_synthetic_root');

        if (! is_string($configuredRoot) || trim($configuredRoot) === '') {
            throw new HistoricalCogsImportGuardException(
                'Historical COGS import refused: approved synthetic root directory is not configured.',
            );
        }

        $canonicalRoot = realpath($configuredRoot);

        if ($canonicalRoot === false || ! is_dir($canonicalRoot)) {
            throw new HistoricalCogsImportGuardException(
                'Historical COGS import refused: approved synthetic root directory does not exist.',
            );
        }

        $candidatePath = ($manifestPath !== null && trim($manifestPath) !== '')
            ? trim($manifestPath)
            : config('acms.historical_cogs.default_synthetic_manifest');

        if (! is_string($candidatePath) || trim($candidatePath) === '') {
            throw new HistoricalCogsImportGuardException(
                'Historical COGS import refused: no manifest path was provided.',
            );
        }

        if (! str_starts_with($candidatePath, DIRECTORY_SEPARATOR)) {
            $candidatePath = base_path($candidatePath);
        }

        $canonicalCandidate = realpath($candidatePath);

        if ($canonicalCandidate === false || ! is_file($canonicalCandidate) || ! is_readable($canonicalCandidate)) {
            throw new HistoricalCogsImportGuardException(
                'Historical COGS import refused: manifest path does not exist or is not readable.',
            );
        }

        $rootPrefix = rtrim($canonicalRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        if (! str_starts_with($canonicalCandidate, $rootPrefix)) {
            throw new HistoricalCogsImportGuardException(
                'Historical COGS import refused: manifest path is outside the approved synthetic fixture directory.',
            );
        }

        if (strtolower(pathinfo($canonicalCandidate, PATHINFO_EXTENSION)) !== 'json') {
            throw new HistoricalCogsImportGuardException(
                'Historical COGS import refused: manifest must be a JSON file.',
            );
        }

        return [$canonicalRoot, $canonicalCandidate];
    }

    private function parseAndValidateManifest(
        string $canonicalRoot,
        string $manifestPath,
        ?string $expectedSha256,
    ): ValidatedHistoricalCogsManifest {
        $rawContents = file_get_contents($manifestPath);

        if ($rawContents === false) {
            throw new HistoricalCogsImportGuardException(
                'Historical COGS import refused: unable to read manifest file.',
            );
        }

        $manifestSha256 = strtolower(hash('sha256', $rawContents));

        if ($expectedSha256 !== null && trim($expectedSha256) !== '') {
            $normalizedExpected = strtolower(trim($expectedSha256));

            if (! hash_equals($normalizedExpected, $manifestSha256)) {
                throw new HistoricalCogsImportGuardException(
                    sprintf(
                        'Historical COGS import refused: manifest SHA-256 mismatch (expected %s, actual %s).',
                        $normalizedExpected,
                        $manifestSha256,
                    ),
                );
            }
        }

        try {
            $decoded = json_decode($rawContents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new HistoricalCogsImportGuardException(
                'Historical COGS import refused: manifest contains invalid JSON.',
            );
        }

        if (! is_array($decoded) || array_is_list($decoded)) {
            throw new HistoricalCogsImportGuardException(
                'Historical COGS import refused: manifest root must be a JSON object.',
            );
        }

        if (($decoded['is_synthetic'] ?? null) !== true) {
            throw new HistoricalCogsImportGuardException(
                'Historical COGS import refused: manifest must explicitly declare is_synthetic = true.',
            );
        }

        $rawDatasetId = $decoded['dataset_id'] ?? null;

        if (! is_string($rawDatasetId) || trim($rawDatasetId) === '' || ! str_starts_with(trim($rawDatasetId), 'synthetic-')) {
            throw new HistoricalCogsImportGuardException(
                'Historical COGS import refused: dataset_id must be a non-empty synthetic-* identifier.',
            );
        }

        $datasetId = trim($rawDatasetId);

        $rawSourceLabel = $decoded['source_label'] ?? null;

        if (! is_string($rawSourceLabel) || trim($rawSourceLabel) === '') {
            throw new HistoricalCogsImportGuardException(
                'Historical COGS import refused: manifest must define a non-empty source_label.',
            );
        }

        $rawRecords = $decoded['records'] ?? null;

        if (! is_array($rawRecords) || ! array_is_list($rawRecords)) {
            throw new HistoricalCogsImportGuardException(
                'Historical COGS import refused: manifest must define a records list.',
            );
        }

        $manifestDir = dirname($manifestPath);
        $rootPrefix = rtrim($canonicalRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $seenProvenanceKeys = [];
        $validatedRecords = [];

        foreach ($rawRecords as $index => $row) {
            if (! is_array($row) || array_is_list($row)) {
                throw new HistoricalCogsImportGuardException(
                    sprintf('Historical COGS import refused: record %d must be a JSON object.', $index),
                );
            }

            $collection = $this->requireNonBlankString($row['collection'] ?? null, sprintf('record %d collection', $index), 64);
            $recordRef = $this->requireNonBlankString($row['record_ref'] ?? null, sprintf('record %d record_ref', $index), 255);
            $provenanceKey = $collection.'::'.$recordRef;

            if (isset($seenProvenanceKeys[$provenanceKey])) {
                throw new HistoricalCogsImportGuardException(
                    sprintf('Historical COGS import refused: duplicate provenance key "%s" in manifest.', $provenanceKey),
                );
            }

            $seenProvenanceKeys[$provenanceKey] = true;

            $declaredType = $this->nullableTrimmedString($row['evidence_type'] ?? null) ?? 'issued_original';

            if (! in_array($declaredType, ['issued_original', 'missing_document', 'conflicting_number', 'communication_only'], true)) {
                throw new HistoricalCogsImportGuardException(
                    sprintf('Historical COGS import refused: unsupported evidence_type "%s" on record "%s".', $declaredType, $recordRef),
                );
            }

            $historicalMemberName = $this->requireNonBlankString(
                $row['historical_member_name'] ?? null,
                sprintf('record "%s" historical_member_name', $recordRef),
                255,
            );
            $coveredPeriodLabel = $this->requireNonBlankString(
                $row['covered_period_label'] ?? null,
                sprintf('record "%s" covered_period_label', $recordRef),
                128,
            );

            $rawControlNumber = is_string($row['control_number'] ?? null) ? $row['control_number'] : null;

            $rawOriginalFile = $this->nullableTrimmedString($row['original_file'] ?? null);
            $resolvedOriginalPath = null;

            if ($rawOriginalFile !== null) {
                $candidateFilePath = str_starts_with($rawOriginalFile, DIRECTORY_SEPARATOR)
                    ? $rawOriginalFile
                    : $manifestDir.DIRECTORY_SEPARATOR.$rawOriginalFile;

                $canonicalFilePath = realpath($candidateFilePath);

                if (
                    $canonicalFilePath === false
                    || ! is_file($canonicalFilePath)
                    || ! is_readable($canonicalFilePath)
                    || ! str_starts_with($canonicalFilePath, $rootPrefix)
                ) {
                    throw new HistoricalCogsImportGuardException(
                        sprintf('Historical COGS import refused: original_file for record "%s" is missing or outside the approved synthetic directory.', $recordRef),
                    );
                }

                $resolvedOriginalPath = $canonicalFilePath;
            }

            $originalSha256 = $this->nullableTrimmedString($row['original_sha256'] ?? null);

            if ($originalSha256 !== null) {
                $originalSha256 = strtolower($originalSha256);

                if (preg_match('/^[0-9a-f]{64}$/', $originalSha256) !== 1) {
                    throw new HistoricalCogsImportGuardException(
                        sprintf('Historical COGS import refused: invalid original_sha256 on record "%s".', $recordRef),
                    );
                }
            }

            $originalFilename = $this->nullableTrimmedString($row['original_filename'] ?? null)
                ?? ($resolvedOriginalPath !== null ? basename($resolvedOriginalPath) : null);

            $rawMetadata = is_array($row['source_metadata'] ?? null) && ! array_is_list($row['source_metadata'])
                ? LegacyPayloadSanitizer::stripCredentials($row['source_metadata'])
                : [];

            $legacyMemberDataset = $this->nullableTrimmedString($row['legacy_member_dataset'] ?? null);
            $legacyMemberCollection = $this->nullableTrimmedString($row['legacy_member_collection'] ?? null);
            $legacyMemberRef = $this->nullableTrimmedString($row['legacy_member_ref'] ?? null);
            $memberPmaNumber = $this->nullableTrimmedString($row['member_pma_number'] ?? null);
            $memberPrcNumber = $this->nullableTrimmedString($row['member_prc_number'] ?? null);
            $returnSourceReference = $this->nullableTrimmedString($row['return_source_reference'] ?? null);
            $returnDate = $this->nullableDateString($row['return_date'] ?? null, $recordRef, 'return_date');
            $returnDateUnknown = (bool) ($row['return_date_unknown'] ?? ($returnDate === null));
            $issuedDate = $this->nullableDateString($row['issued_date'] ?? null, $recordRef, 'issued_date');
            $issuedDateUnknown = (bool) ($row['issued_date_unknown'] ?? ($issuedDate === null));
            $sendChannel = $this->nullableTrimmedString($row['send_channel'] ?? null);
            $sendRecipientSummary = $this->nullableTrimmedString($row['send_recipient_summary'] ?? null);
            $sendReference = $this->nullableTrimmedString($row['send_reference'] ?? null);
            $sentAt = $this->nullableTrimmedString($row['sent_at'] ?? null);
            $sendDateUnknown = (bool) ($row['send_date_unknown'] ?? false);
            $communicationNotes = $this->nullableTrimmedString($row['communication_notes'] ?? null);
            $documentMissing = (bool) ($row['document_missing'] ?? false);
            $provenanceNotes = $this->nullableTrimmedString($row['provenance_notes'] ?? null);

            $fingerprintBasis = [
                'dataset_id' => $datasetId,
                'collection' => $collection,
                'record_ref' => $recordRef,
                'evidence_type' => $declaredType,
                'legacy_member_dataset' => $legacyMemberDataset,
                'legacy_member_collection' => $legacyMemberCollection,
                'legacy_member_ref' => $legacyMemberRef,
                'member_pma_number' => $memberPmaNumber,
                'member_prc_number' => $memberPrcNumber,
                'historical_member_name' => $historicalMemberName,
                'covered_period_label' => $coveredPeriodLabel,
                'control_number' => $rawControlNumber,
                'return_source_reference' => $returnSourceReference,
                'return_date' => $returnDate,
                'return_date_unknown' => $returnDateUnknown,
                'issued_date' => $issuedDate,
                'issued_date_unknown' => $issuedDateUnknown,
                'send_channel' => $sendChannel,
                'send_recipient_summary' => $sendRecipientSummary,
                'send_reference' => $sendReference,
                'sent_at' => $sentAt,
                'send_date_unknown' => $sendDateUnknown,
                'communication_notes' => $communicationNotes,
                'document_missing' => $documentMissing,
                'original_filename' => $originalFilename,
                'original_sha256' => $originalSha256,
                'provenance_notes' => $provenanceNotes,
            ];

            $recordFingerprint = strtolower(hash('sha256', json_encode($fingerprintBasis, JSON_THROW_ON_ERROR)));

            $validatedRecords[] = new ValidatedHistoricalCogsRecord(
                collection: $collection,
                recordRef: $recordRef,
                declaredEvidenceType: $declaredType,
                legacyMemberDataset: $legacyMemberDataset,
                legacyMemberCollection: $legacyMemberCollection,
                legacyMemberRef: $legacyMemberRef,
                memberPmaNumber: $memberPmaNumber,
                memberPrcNumber: $memberPrcNumber,
                historicalMemberName: $historicalMemberName,
                coveredPeriodLabel: $coveredPeriodLabel,
                rawControlNumber: $rawControlNumber,
                returnSourceReference: $returnSourceReference,
                returnDate: $returnDate,
                returnDateUnknown: $returnDateUnknown,
                issuedDate: $issuedDate,
                issuedDateUnknown: $issuedDateUnknown,
                sendChannel: $sendChannel,
                sendRecipientSummary: $sendRecipientSummary,
                sendReference: $sendReference,
                sentAt: $sentAt,
                sendDateUnknown: $sendDateUnknown,
                communicationNotes: $communicationNotes,
                documentMissing: $documentMissing,
                resolvedOriginalFilePath: $resolvedOriginalPath,
                originalFilename: $originalFilename,
                originalSha256: $originalSha256,
                provenanceNotes: $provenanceNotes,
                sourceMetadata: $rawMetadata,
                recordFingerprint: $recordFingerprint,
            );
        }

        return new ValidatedHistoricalCogsManifest(
            datasetId: $datasetId,
            sourceLabel: trim($rawSourceLabel),
            manifestSha256: $manifestSha256,
            isSynthetic: true,
            records: $validatedRecords,
        );
    }

    private function requireNonBlankString(mixed $value, string $fieldLabel, int $maxLength): string
    {
        if (! is_string($value) || trim($value) === '') {
            throw new HistoricalCogsImportGuardException(
                sprintf('Historical COGS import refused: %s must be a non-blank string.', $fieldLabel),
            );
        }

        $trimmed = trim($value);

        if (mb_strlen($trimmed) > $maxLength) {
            throw new HistoricalCogsImportGuardException(
                sprintf('Historical COGS import refused: %s exceeds %d characters.', $fieldLabel, $maxLength),
            );
        }

        return $trimmed;
    }

    private function nullableTrimmedString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function nullableDateString(mixed $value, string $recordRef, string $field): ?string
    {
        $trimmed = $this->nullableTrimmedString($value);

        if ($trimmed === null) {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            throw new HistoricalCogsImportGuardException(
                sprintf('Historical COGS import refused: %s on record "%s" must be YYYY-MM-DD.', $field, $recordRef),
            );
        }

        return $trimmed;
    }
}
