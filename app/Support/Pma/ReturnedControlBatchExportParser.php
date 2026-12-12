<?php

namespace App\Support\Pma;

use App\Enums\ReturnedControlBatchSourceFormat;
use Illuminate\Validation\ValidationException;
use JsonException;

class ReturnedControlBatchExportParser
{
    public const string JSON_SCHEMA_VERSION = 'pma_returned_controls_export_v1';

    public function parse(
        string $rawContent,
        ReturnedControlBatchSourceFormat $format,
        string $errorField = 'export_payload',
    ): ParsedReturnedControlBatchExport {
        $sizeBytes = strlen($rawContent);
        $maxSizeBytes = max(1, (int) config('acms.returned_control_batches.max_size_bytes', 2 * 1024 * 1024));
        $maxTabs = max(1, (int) config('acms.returned_control_batches.max_tabs', 50));
        $maxRows = max(1, (int) config('acms.returned_control_batches.max_rows', 2000));

        if ($sizeBytes === 0 || trim($rawContent) === '') {
            throw ValidationException::withMessages([
                $errorField => 'The returned control batch export is empty.',
            ]);
        }

        if ($sizeBytes > $maxSizeBytes) {
            throw ValidationException::withMessages([
                $errorField => sprintf('The returned control batch export exceeds the maximum allowed size of %d bytes.', $maxSizeBytes),
            ]);
        }

        if (str_contains($rawContent, "\0") || ! mb_check_encoding($rawContent, 'UTF-8')) {
            throw ValidationException::withMessages([
                $errorField => 'The returned control batch export must be valid UTF-8 text without binary bytes.',
            ]);
        }

        $cleanContent = str_starts_with($rawContent, "\xEF\xBB\xBF")
            ? substr($rawContent, 3)
            : $rawContent;

        $normalizedLineEndings = str_replace(["\r\n", "\r"], "\n", $cleanContent);
        $sourceSha256 = hash('sha256', $normalizedLineEndings);

        return match ($format) {
            ReturnedControlBatchSourceFormat::Json => $this->parseJson(
                content: $normalizedLineEndings,
                sourceSha256: $sourceSha256,
                sourceSizeBytes: $sizeBytes,
                maxTabs: $maxTabs,
                maxRows: $maxRows,
                errorField: $errorField,
            ),
            ReturnedControlBatchSourceFormat::Csv => $this->parseCsv(
                content: $normalizedLineEndings,
                sourceSha256: $sourceSha256,
                sourceSizeBytes: $sizeBytes,
                maxTabs: $maxTabs,
                maxRows: $maxRows,
                errorField: $errorField,
            ),
        };
    }

    private function parseJson(
        string $content,
        string $sourceSha256,
        int $sourceSizeBytes,
        int $maxTabs,
        int $maxRows,
        string $errorField,
    ): ParsedReturnedControlBatchExport {
        try {
            $decoded = json_decode($content, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages([
                $errorField => 'The JSON export could not be parsed. Supply a valid UTF-8 JSON document.',
            ]);
        }

        if (! is_array($decoded) || array_is_list($decoded)) {
            throw ValidationException::withMessages([
                $errorField => 'The JSON export root must be an object containing schema_version and tabs.',
            ]);
        }

        $schemaVersion = $decoded['schema_version'] ?? null;

        if (! is_string($schemaVersion) || trim($schemaVersion) !== self::JSON_SCHEMA_VERSION) {
            throw ValidationException::withMessages([
                $errorField => sprintf('Unsupported export schema_version. Expected "%s".', self::JSON_SCHEMA_VERSION),
            ]);
        }

        $tabsRaw = $decoded['tabs'] ?? null;

        if (! is_array($tabsRaw) || ! array_is_list($tabsRaw) || $tabsRaw === []) {
            throw ValidationException::withMessages([
                $errorField => 'The JSON export must include a non-empty list of tabs.',
            ]);
        }

        if (count($tabsRaw) > $maxTabs) {
            throw ValidationException::withMessages([
                $errorField => sprintf('The export exceeds the maximum of %d tabs per batch.', $maxTabs),
            ]);
        }

        $exportLabel = is_string($decoded['export_label'] ?? null)
            ? PmaStringNormalizer::optionalString($decoded['export_label'])
            : null;

        $seenTabs = [];
        $seenCoordinates = [];
        $tabNames = [];
        $rows = [];
        $sequence = 0;

        foreach ($tabsRaw as $tabIndex => $tabItem) {
            if (! is_array($tabItem) || array_is_list($tabItem)) {
                throw ValidationException::withMessages([
                    $errorField => sprintf('Tab entry #%d must be an object with tab_name and rows.', $tabIndex + 1),
                ]);
            }

            $tabName = is_string($tabItem['tab_name'] ?? null) ? trim($tabItem['tab_name']) : '';

            if ($tabName === '' || mb_strlen($tabName, 'UTF-8') > 255) {
                throw ValidationException::withMessages([
                    $errorField => sprintf('Tab entry #%d must include a non-empty tab_name (max 255 characters).', $tabIndex + 1),
                ]);
            }

            $tabKey = mb_strtolower($tabName, 'UTF-8');

            if (isset($seenTabs[$tabKey])) {
                throw ValidationException::withMessages([
                    $errorField => sprintf('Duplicate tab_name "%s" detected in export.', $tabName),
                ]);
            }

            $seenTabs[$tabKey] = true;
            $tabNames[] = $tabName;

            $tabRowsRaw = $tabItem['rows'] ?? null;

            if (! is_array($tabRowsRaw) || ! array_is_list($tabRowsRaw)) {
                throw ValidationException::withMessages([
                    $errorField => sprintf('Tab "%s" must provide a rows list.', $tabName),
                ]);
            }

            foreach ($tabRowsRaw as $rowIndex => $rawRow) {
                $sequence++;

                if ($sequence > $maxRows) {
                    throw ValidationException::withMessages([
                        $errorField => sprintf('The export exceeds the maximum of %d rows per batch.', $maxRows),
                    ]);
                }

                if (! is_array($rawRow) || array_is_list($rawRow)) {
                    $rowNumber = $rowIndex + 1;
                    $coordKey = $tabKey.':'.$rowNumber;

                    if (isset($seenCoordinates[$coordKey])) {
                        throw ValidationException::withMessages([
                            $errorField => sprintf('Duplicate source coordinate detected for tab "%s" row #%d.', $tabName, $rowNumber),
                        ]);
                    }

                    $seenCoordinates[$coordKey] = true;
                    $rows[] = new ParsedReturnedControlBatchRow(
                        rowSequence: $sequence,
                        sourceTab: $tabName,
                        sourceRowNumber: $rowNumber,
                        rowKind: 'malformed',
                        isMalformedShape: true,
                        controlNumberLiteral: null,
                        memberId: null,
                        reportedMemberName: null,
                        reportedPmaNumber: null,
                        fiscalYearId: null,
                        reportedFiscalPeriod: null,
                        rawExternalReturnDate: null,
                        rawExternalIssuanceDate: null,
                        rawLinkageMode: null,
                        filingReferences: [],
                        requestReferences: [],
                        filingIds: [],
                        requestIds: [],
                        rawNoRemittanceReason: null,
                        noRemittanceEvidenceSource: null,
                        noRemittanceEvidenceBasis: null,
                        noRemittanceConfirmed: false,
                        returnSourceReference: null,
                        provenanceNotes: null,
                        rawPayload: ['raw_value' => $this->sanitizePayloadValue($rawRow)],
                    );

                    continue;
                }

                $rowNumberRaw = $rawRow['row_number'] ?? $rawRow['source_row_number'] ?? null;
                $rowNumber = $this->parseRowNumber($rowNumberRaw, $rowIndex + 1, $tabName, $errorField);
                $coordKey = $tabKey.':'.$rowNumber;

                if (isset($seenCoordinates[$coordKey])) {
                    throw ValidationException::withMessages([
                        $errorField => sprintf('Duplicate source coordinate detected for tab "%s" row #%d.', $tabName, $rowNumber),
                    ]);
                }

                $seenCoordinates[$coordKey] = true;
                $rows[] = $this->buildParsedRow(
                    rowSequence: $sequence,
                    sourceTab: $tabName,
                    sourceRowNumber: $rowNumber,
                    rawRow: $rawRow,
                );
            }
        }

        if ($rows === []) {
            throw ValidationException::withMessages([
                $errorField => 'The export contains zero rows across its tabs.',
            ]);
        }

        return new ParsedReturnedControlBatchExport(
            format: ReturnedControlBatchSourceFormat::Json,
            exportLabel: $exportLabel,
            tabs: $tabNames,
            rows: $rows,
            sourceSha256: $sourceSha256,
            sourceSizeBytes: $sourceSizeBytes,
        );
    }

    private function parseCsv(
        string $content,
        string $sourceSha256,
        int $sourceSizeBytes,
        int $maxTabs,
        int $maxRows,
        string $errorField,
    ): ParsedReturnedControlBatchExport {
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw ValidationException::withMessages([
                $errorField => 'Unable to read CSV export stream.',
            ]);
        }

        try {
            fwrite($stream, $content);
            rewind($stream);

            $headers = null;
            $lineNumber = 0;

            while (($record = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                $lineNumber++;

                if ($this->isBlankCsvRow($record)) {
                    continue;
                }

                $headers = array_map(
                    static fn (?string $header): string => mb_strtolower(trim((string) $header), 'UTF-8'),
                    $record,
                );
                break;
            }

            if ($headers === null) {
                throw ValidationException::withMessages([
                    $errorField => 'The CSV export does not contain a valid header row.',
                ]);
            }

            if (count(array_unique($headers)) !== count($headers) || in_array('', $headers, true)) {
                throw ValidationException::withMessages([
                    $errorField => 'CSV headers must be non-empty and unique.',
                ]);
            }

            if (! in_array('source_tab', $headers, true) || ! in_array('control_number', $headers, true)) {
                throw ValidationException::withMessages([
                    $errorField => 'The CSV export must include at least "source_tab" and "control_number" columns.',
                ]);
            }

            $tabNames = [];
            $seenTabs = [];
            $seenCoordinates = [];
            $rows = [];
            $sequence = 0;

            while (($record = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                $lineNumber++;

                if ($this->isBlankCsvRow($record)) {
                    continue;
                }

                if (count($record) > count($headers)) {
                    throw ValidationException::withMessages([
                        $errorField => sprintf('CSV line %d has more columns than the header row.', $lineNumber),
                    ]);
                }

                $assoc = [];

                foreach ($headers as $index => $columnName) {
                    $cell = $record[$index] ?? null;
                    $assoc[$columnName] = is_string($cell) ? trim($cell) : null;
                }

                $tabName = trim((string) ($assoc['source_tab'] ?? ''));

                if ($tabName === '' || mb_strlen($tabName, 'UTF-8') > 255) {
                    throw ValidationException::withMessages([
                        $errorField => sprintf('CSV line %d is missing a valid source_tab value.', $lineNumber),
                    ]);
                }

                $tabKey = mb_strtolower($tabName, 'UTF-8');

                if (! isset($seenTabs[$tabKey])) {
                    $seenTabs[$tabKey] = true;
                    $tabNames[] = $tabName;

                    if (count($tabNames) > $maxTabs) {
                        throw ValidationException::withMessages([
                            $errorField => sprintf('The export exceeds the maximum of %d tabs per batch.', $maxTabs),
                        ]);
                    }
                }

                $sequence++;

                if ($sequence > $maxRows) {
                    throw ValidationException::withMessages([
                        $errorField => sprintf('The export exceeds the maximum of %d rows per batch.', $maxRows),
                    ]);
                }

                $rowNumberRaw = $assoc['source_row_number'] ?? $assoc['row_number'] ?? null;
                $rowNumber = $this->parseRowNumber($rowNumberRaw, $lineNumber, $tabName, $errorField);
                $coordKey = $tabKey.':'.$rowNumber;

                if (isset($seenCoordinates[$coordKey])) {
                    throw ValidationException::withMessages([
                        $errorField => sprintf('Duplicate source coordinate detected for tab "%s" row #%d.', $tabName, $rowNumber),
                    ]);
                }

                $seenCoordinates[$coordKey] = true;
                $rows[] = $this->buildParsedRow(
                    rowSequence: $sequence,
                    sourceTab: $tabName,
                    sourceRowNumber: $rowNumber,
                    rawRow: $assoc,
                );
            }
        } finally {
            fclose($stream);
        }

        if ($rows === []) {
            throw ValidationException::withMessages([
                $errorField => 'The CSV export contains no data rows.',
            ]);
        }

        return new ParsedReturnedControlBatchExport(
            format: ReturnedControlBatchSourceFormat::Csv,
            exportLabel: null,
            tabs: $tabNames,
            rows: $rows,
            sourceSha256: $sourceSha256,
            sourceSizeBytes: $sourceSizeBytes,
        );
    }

    /**
     * @param  array<array-key, mixed>  $rawRow
     */
    private function buildParsedRow(
        int $rowSequence,
        string $sourceTab,
        int $sourceRowNumber,
        array $rawRow,
    ): ParsedReturnedControlBatchRow {
        $rowKindRaw = $this->extractOptionalString($rawRow['row_kind'] ?? $rawRow['row_type'] ?? null);
        $rowKind = $rowKindRaw !== null ? mb_strtolower($rowKindRaw, 'UTF-8') : 'control_return';

        $isMalformedShape = false;

        if (mb_strlen($rowKind, 'UTF-8') > 64) {
            $rowKind = mb_substr($rowKind, 0, 64, 'UTF-8');
            $isMalformedShape = true;
        }

        $controlRaw = $rawRow['control_number'] ?? $rawRow['control_number_literal'] ?? null;
        $controlLiteral = $this->extractScalarString($controlRaw);

        if ($controlRaw !== null && ! is_scalar($controlRaw)) {
            $isMalformedShape = true;
        }

        $memberId = $this->extractOptionalPositiveInt($rawRow['member_id'] ?? null, $isMalformedShape);
        $reportedMemberName = $this->extractOptionalString($rawRow['reported_member_name'] ?? $rawRow['member_name'] ?? null);
        $reportedPmaNumber = $this->extractOptionalString($rawRow['reported_pma_number'] ?? $rawRow['pma_number'] ?? null);
        $fiscalYearId = $this->extractOptionalPositiveInt($rawRow['fiscal_year_id'] ?? null, $isMalformedShape);
        $reportedFiscalPeriod = $this->extractOptionalString($rawRow['fiscal_period'] ?? $rawRow['reported_fiscal_period'] ?? null);
        $rawExternalReturnDate = $this->extractOptionalString($rawRow['external_return_date'] ?? $rawRow['return_date'] ?? null);
        $rawExternalIssuanceDate = $this->extractOptionalString($rawRow['external_issuance_date'] ?? $rawRow['issuance_date'] ?? null);
        $rawLinkageMode = $this->extractOptionalString($rawRow['remittance_linkage_mode'] ?? null);

        $filingReferences = $this->extractStringList(
            $rawRow['filing_references'] ?? $rawRow['filing_reference'] ?? null,
            $isMalformedShape,
        );
        $requestReferences = $this->extractStringList(
            $rawRow['request_references'] ?? $rawRow['request_reference'] ?? null,
            $isMalformedShape,
        );
        $filingIds = $this->extractPositiveIntList(
            $rawRow['pma_remittance_filing_ids'] ?? $rawRow['pma_remittance_filing_id'] ?? null,
            $isMalformedShape,
        );
        $requestIds = $this->extractPositiveIntList(
            $rawRow['cogs_control_number_request_ids'] ?? $rawRow['cogs_control_number_request_id'] ?? null,
            $isMalformedShape,
        );

        $rawNoRemittanceReason = $this->extractOptionalString($rawRow['no_remittance_reason'] ?? null);
        $noRemittanceEvidenceSource = $this->extractOptionalString($rawRow['no_remittance_evidence_source'] ?? null);
        $noRemittanceEvidenceBasis = $this->extractOptionalString($rawRow['no_remittance_evidence_basis'] ?? null);
        $noRemittanceConfirmed = $this->extractBoolean($rawRow['no_remittance_confirmed'] ?? false);
        $returnSourceReference = $this->extractOptionalString($rawRow['return_source_reference'] ?? null);
        $provenanceNotes = $this->extractOptionalString($rawRow['notes'] ?? $rawRow['provenance_notes'] ?? null);

        $sanitizedPayload = [];

        foreach ($rawRow as $key => $value) {
            if (is_string($key) && $key !== '') {
                $sanitizedPayload[$key] = $this->sanitizePayloadValue($value);
            }
        }

        return new ParsedReturnedControlBatchRow(
            rowSequence: $rowSequence,
            sourceTab: $sourceTab,
            sourceRowNumber: $sourceRowNumber,
            rowKind: $rowKind,
            isMalformedShape: $isMalformedShape,
            controlNumberLiteral: $controlLiteral,
            memberId: $memberId,
            reportedMemberName: $reportedMemberName,
            reportedPmaNumber: $reportedPmaNumber,
            fiscalYearId: $fiscalYearId,
            reportedFiscalPeriod: $reportedFiscalPeriod,
            rawExternalReturnDate: $rawExternalReturnDate,
            rawExternalIssuanceDate: $rawExternalIssuanceDate,
            rawLinkageMode: $rawLinkageMode,
            filingReferences: $filingReferences,
            requestReferences: $requestReferences,
            filingIds: $filingIds,
            requestIds: $requestIds,
            rawNoRemittanceReason: $rawNoRemittanceReason,
            noRemittanceEvidenceSource: $noRemittanceEvidenceSource,
            noRemittanceEvidenceBasis: $noRemittanceEvidenceBasis,
            noRemittanceConfirmed: $noRemittanceConfirmed,
            returnSourceReference: $returnSourceReference,
            provenanceNotes: $provenanceNotes,
            rawPayload: $sanitizedPayload,
        );
    }

    private function parseRowNumber(
        mixed $rawValue,
        int $fallback,
        string $tabName,
        string $errorField,
    ): int {
        if ($rawValue === null || (is_string($rawValue) && trim($rawValue) === '')) {
            return $fallback;
        }

        if (is_int($rawValue) && $rawValue > 0) {
            return $rawValue;
        }

        if (is_string($rawValue) && ctype_digit(trim($rawValue))) {
            $parsed = (int) trim($rawValue);

            if ($parsed > 0) {
                return $parsed;
            }
        }

        throw ValidationException::withMessages([
            $errorField => sprintf('Tab "%s" contains a non-positive or invalid row_number value.', $tabName),
        ]);
    }

    /**
     * @param  list<string|null>  $record
     */
    private function isBlankCsvRow(array $record): bool
    {
        foreach ($record as $cell) {
            if ($cell !== null && trim($cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private function extractOptionalString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        return PmaStringNormalizer::optionalString($value);
    }

    private function extractScalarString(mixed $value): ?string
    {
        if ($value === null || ! is_scalar($value) || is_bool($value)) {
            return null;
        }

        return PmaStringNormalizer::optionalString((string) $value);
    }

    private function extractOptionalPositiveInt(mixed $value, bool &$malformed): ?int
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (is_int($value) && $value > 0) {
            return $value;
        }

        if (is_string($value) && ctype_digit(trim($value))) {
            $parsed = (int) trim($value);

            if ($parsed > 0) {
                return $parsed;
            }
        }

        $malformed = true;

        return null;
    }

    /**
     * @return list<string>
     */
    private function extractStringList(mixed $value, bool &$malformed): array
    {
        if ($value === null) {
            return [];
        }

        $items = [];

        if (is_string($value)) {
            $trimmed = trim($value);

            if ($trimmed === '') {
                return [];
            }

            $parts = preg_split('/[;|]+/', $trimmed) ?: [];

            foreach ($parts as $part) {
                $clean = trim($part);

                if ($clean !== '') {
                    $items[$clean] = $clean;
                }
            }

            return array_values($items);
        }

        if (is_array($value)) {
            foreach ($value as $entry) {
                if (! is_scalar($entry) || is_bool($entry)) {
                    $malformed = true;

                    continue;
                }

                $clean = trim((string) $entry);

                if ($clean !== '') {
                    $items[$clean] = $clean;
                }
            }

            return array_values($items);
        }

        $malformed = true;

        return [];
    }

    /**
     * @return list<int>
     */
    private function extractPositiveIntList(mixed $value, bool &$malformed): array
    {
        if ($value === null) {
            return [];
        }

        $rawItems = is_array($value)
            ? $value
            : (is_string($value) && trim($value) !== '' ? (preg_split('/[;|,]+/', trim($value)) ?: []) : [$value]);

        $ids = [];

        foreach ($rawItems as $entry) {
            if ($entry === null || (is_string($entry) && trim($entry) === '')) {
                continue;
            }

            if (is_int($entry) && $entry > 0) {
                $ids[$entry] = $entry;

                continue;
            }

            if (is_string($entry) && ctype_digit(trim($entry))) {
                $parsed = (int) trim($entry);

                if ($parsed > 0) {
                    $ids[$parsed] = $parsed;

                    continue;
                }
            }

            $malformed = true;
        }

        return array_values($ids);
    }

    private function extractBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value === 1;
        }

        if (is_string($value)) {
            return in_array(mb_strtolower(trim($value), 'UTF-8'), ['true', '1', 'yes'], true);
        }

        return false;
    }

    private function sanitizePayloadValue(mixed $value, int $depth = 0): mixed
    {
        if ($depth >= 5) {
            return null;
        }

        if ($value === null || is_bool($value) || is_int($value) || is_float($value)) {
            return $value;
        }

        if (is_string($value)) {
            return mb_substr($value, 0, 2000, 'UTF-8');
        }

        if (is_array($value)) {
            $result = [];

            foreach ($value as $k => $v) {
                $result[$k] = $this->sanitizePayloadValue($v, $depth + 1);
            }

            return $result;
        }

        return null;
    }
}
