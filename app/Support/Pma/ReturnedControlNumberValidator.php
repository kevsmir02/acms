<?php

namespace App\Support\Pma;

use App\Enums\PmaNoRemittanceReason;
use App\Enums\PmaReturnedControlLinkageMode;
use Carbon\CarbonImmutable;

class ReturnedControlNumberValidator
{
    /**
     * @return array<string, string>
     */
    public static function validate(
        string $controlNumberLiteral,
        string $returnSource,
        ?string $returnSourceReference,
        ?int $memberId,
        ?string $reportedMemberName,
        ?string $reportedPmaNumber,
        ?int $fiscalYearId,
        ?string $reportedFiscalPeriod,
        ?string $externalReturnDate,
        bool $externalReturnDateUnknown,
        ?string $externalIssuanceDate,
        bool $externalIssuanceDateUnknown,
        PmaReturnedControlLinkageMode $remittanceLinkageMode,
        ?int $pmaRemittanceFilingId,
        ?int $cogsControlNumberRequestId,
        ?int $cogsControlNumberRequestLinkId,
        ?PmaNoRemittanceReason $noRemittanceReason,
        ?string $noRemittanceEvidenceSource,
        ?string $noRemittanceEvidenceBasis,
        bool $noRemittanceConfirmed,
        ?string $provenanceNotes,
        ?string $idempotencyKey,
    ): array {
        $errors = [];

        $trimmedLiteral = self::normalizeLiteral($controlNumberLiteral);
        $literalError = self::validateControlNumberLiteral($controlNumberLiteral);

        if ($literalError !== null) {
            $errors['control_number_literal'] = $literalError;
        }

        $sourceError = self::validateReturnSource($returnSource, $trimmedLiteral);

        if ($sourceError !== null) {
            $errors['return_source'] = $sourceError;
        }

        $sourceRefError = self::validateReturnSourceReference($returnSourceReference);

        if ($sourceRefError !== null) {
            $errors['return_source_reference'] = $sourceRefError;
        }

        $normalizedMemberName = PmaStringNormalizer::optionalString($reportedMemberName);
        $normalizedPmaNumber = PmaStringNormalizer::optionalString($reportedPmaNumber);

        if ($memberId === null && $normalizedMemberName === null && $normalizedPmaNumber === null) {
            $errors['member_id'] = 'Select a Member or enter the member name or PMA number reported on the PMA return.';
        }

        if ($normalizedMemberName !== null && mb_strlen($normalizedMemberName, 'UTF-8') > 255) {
            $errors['reported_member_name'] = 'Reported member name must not exceed 255 characters.';
        }

        if ($normalizedPmaNumber !== null && mb_strlen($normalizedPmaNumber, 'UTF-8') > 64) {
            $errors['reported_pma_number'] = 'Reported PMA number must not exceed 64 characters.';
        }

        $normalizedFiscalPeriod = PmaStringNormalizer::optionalString($reportedFiscalPeriod);

        if ($normalizedFiscalPeriod !== null && mb_strlen($normalizedFiscalPeriod, 'UTF-8') > 128) {
            $errors['reported_fiscal_period'] = 'Reported fiscal period must not exceed 128 characters.';
        }

        self::validateDatePair(
            field: 'external_return_date',
            label: 'External PMA return date',
            dateValue: $externalReturnDate,
            isUnknown: $externalReturnDateUnknown,
            errors: $errors,
        );

        self::validateDatePair(
            field: 'external_issuance_date',
            label: 'External PMA issuance date',
            dateValue: $externalIssuanceDate,
            isUnknown: $externalIssuanceDateUnknown,
            errors: $errors,
        );

        if ($remittanceLinkageMode === PmaReturnedControlLinkageMode::EvidencedRemittance) {
            if (
                $pmaRemittanceFilingId === null
                && $cogsControlNumberRequestId === null
                && $cogsControlNumberRequestLinkId === null
            ) {
                $errors['pma_remittance_filing_id'] = 'Select an evidenced PMA remittance filing, COGS control-number request, or request-to-filing link.';
            }

            if (
                $noRemittanceReason !== null
                || PmaStringNormalizer::optionalString($noRemittanceEvidenceSource) !== null
                || PmaStringNormalizer::optionalString($noRemittanceEvidenceBasis) !== null
                || $noRemittanceConfirmed
            ) {
                $errors['remittance_linkage_mode'] = 'Do not supply no-remittance exception fields when linking to an evidenced PMA filing or request.';
            }
        } elseif ($remittanceLinkageMode === PmaReturnedControlLinkageMode::EvidencedNoRemittance) {
            if ($pmaRemittanceFilingId !== null || $cogsControlNumberRequestLinkId !== null) {
                $errors['remittance_linkage_mode'] = 'An evidenced no-remittance case must not attach a PMA remittance filing or filing link.';
            }

            foreach (self::validateNoRemittanceEvidence(
                reason: $noRemittanceReason,
                evidenceSource: $noRemittanceEvidenceSource,
                evidenceBasis: $noRemittanceEvidenceBasis,
                confirmed: $noRemittanceConfirmed,
            ) as $field => $message) {
                $errors[$field] = $message;
            }
        } else {
            if (
                $pmaRemittanceFilingId !== null
                || $cogsControlNumberRequestId !== null
                || $cogsControlNumberRequestLinkId !== null
                || $noRemittanceReason !== null
                || PmaStringNormalizer::optionalString($noRemittanceEvidenceSource) !== null
                || PmaStringNormalizer::optionalString($noRemittanceEvidenceBasis) !== null
                || $noRemittanceConfirmed
            ) {
                $errors['remittance_linkage_mode'] = 'Clear filing, request, and no-remittance exception fields when recording an unlinked pending return.';
            }
        }

        $normalizedNotes = PmaStringNormalizer::optionalString($provenanceNotes);

        if ($normalizedNotes !== null && mb_strlen($normalizedNotes, 'UTF-8') > 2000) {
            $errors['provenance_notes'] = 'Provenance notes must not exceed 2000 characters.';
        }

        $normalizedIdempotencyKey = PmaStringNormalizer::optionalString($idempotencyKey);

        if ($normalizedIdempotencyKey !== null && mb_strlen($normalizedIdempotencyKey, 'UTF-8') > 128) {
            $errors['idempotency_key'] = 'Submission key must not exceed 128 characters.';
        }

        return $errors;
    }

    public static function validateControlNumberLiteral(string $controlNumberLiteral): ?string
    {
        $trimmedLiteral = self::normalizeLiteral($controlNumberLiteral);

        if ($trimmedLiteral === '') {
            return 'Enter the returned PMA control number exactly as supplied.';
        }

        if (mb_strlen($trimmedLiteral, 'UTF-8') > 255) {
            return 'Returned control number must not exceed 255 characters.';
        }

        if (self::containsUrlOrUnsafeScheme($trimmedLiteral)) {
            return 'Enter a PMA control number value, not a URL or URI.';
        }

        if (self::isPlaceholderValue($trimmedLiteral)) {
            return 'Enter a literal returned control number rather than a placeholder or unknown value.';
        }

        if (preg_match('/[a-z0-9]/i', $trimmedLiteral) !== 1) {
            return 'Returned control number must include alphanumeric characters.';
        }

        return null;
    }

    public static function validateReturnSource(string $returnSource, ?string $controlNumberLiteral = null): ?string
    {
        $trimmedSource = trim($returnSource);
        $collapsedSource = trim((string) preg_replace('/\s+/', ' ', $trimmedSource));

        if ($collapsedSource === '') {
            return 'Identify the PMA return source (for example, the acknowledgment email or transmittal batch).';
        }

        if (mb_strlen($trimmedSource, 'UTF-8') > 255) {
            return 'Return source must not exceed 255 characters.';
        }

        if (self::isBareUrlOrUnsafeText($collapsedSource)) {
            return 'Name a verifiable return source rather than supplying a bare URL.';
        }

        if (mb_strlen($collapsedSource, 'UTF-8') < 5) {
            return 'Enter at least 5 characters identifying the PMA return source.';
        }

        if (self::isPlaceholderValue($collapsedSource)) {
            return 'Name an identifiable return source rather than a placeholder or guess.';
        }

        $trimmedLiteral = $controlNumberLiteral !== null ? self::normalizeLiteral($controlNumberLiteral) : '';

        if ($trimmedLiteral !== '' && self::alphanumericLower($collapsedSource) === self::alphanumericLower($trimmedLiteral)) {
            return 'Name the source record or channel rather than repeating the control number.';
        }

        return null;
    }

    public static function validateReturnSourceReference(?string $returnSourceReference): ?string
    {
        $normalizedSourceRef = PmaStringNormalizer::optionalString($returnSourceReference);

        if ($normalizedSourceRef === null) {
            return null;
        }

        if (mb_strlen($normalizedSourceRef, 'UTF-8') > 500) {
            return 'Return source reference must not exceed 500 characters.';
        }

        if (self::hasUnsafeUriScheme($normalizedSourceRef)) {
            return 'Return source reference cannot use an unsafe or unsupported URI scheme.';
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    public static function validateNoRemittanceEvidence(
        ?PmaNoRemittanceReason $reason,
        ?string $evidenceSource,
        ?string $evidenceBasis,
        bool $confirmed,
    ): array {
        $errors = [];

        if ($reason === null) {
            $errors['no_remittance_reason'] = 'Select the documented reason no PMA remittance filing applies.';
        }

        $noRemSource = PmaStringNormalizer::optionalString($evidenceSource);
        $collapsedNoRemSource = $noRemSource !== null
            ? trim((string) preg_replace('/\s+/', ' ', $noRemSource))
            : '';

        if ($noRemSource === null || $collapsedNoRemSource === '') {
            $errors['no_remittance_evidence_source'] = 'Identify the authoritative source evidencing why no PMA remittance filing applies.';
        } elseif (mb_strlen($noRemSource, 'UTF-8') > 255) {
            $errors['no_remittance_evidence_source'] = 'No-remittance evidence source must not exceed 255 characters.';
        } elseif (self::isBareUrlOrUnsafeText($collapsedNoRemSource)) {
            $errors['no_remittance_evidence_source'] = 'Name a verifiable record or source rather than supplying a bare URL.';
        } elseif (mb_strlen($collapsedNoRemSource, 'UTF-8') < 5 || self::isPlaceholderValue($collapsedNoRemSource)) {
            $errors['no_remittance_evidence_source'] = 'Enter at least 5 characters naming a verifiable source for the no-remittance exception.';
        }

        $noRemBasis = PmaStringNormalizer::optionalString($evidenceBasis);
        $collapsedNoRemBasis = $noRemBasis !== null
            ? trim((string) preg_replace('/\s+/', ' ', $noRemBasis))
            : '';

        if ($noRemBasis === null || $collapsedNoRemBasis === '') {
            $errors['no_remittance_evidence_basis'] = 'Describe the supporting evidence establishing the no-remittance exception (for example, approved exempt classification or PMA dues exemption).';
        } elseif (mb_strlen($noRemBasis, 'UTF-8') > 2000) {
            $errors['no_remittance_evidence_basis'] = 'No-remittance evidence basis must not exceed 2000 characters.';
        } elseif (self::isBareUrlOrUnsafeText($collapsedNoRemBasis)) {
            $errors['no_remittance_evidence_basis'] = 'Provide descriptive evidence rather than a bare URL.';
        } elseif (mb_strlen($collapsedNoRemBasis, 'UTF-8') < 10 || self::isPlaceholderValue($collapsedNoRemBasis)) {
            $errors['no_remittance_evidence_basis'] = 'Enter at least 10 characters of descriptive evidence for the no-remittance exception.';
        }

        if (! $confirmed) {
            $errors['no_remittance_confirmed'] = 'Confirm that explicit evidence supports recording this returned control without a PMA remittance filing.';
        }

        return $errors;
    }

    public static function normalizeLiteral(string $value): string
    {
        return trim($value);
    }

    public static function normalizeControlNumberKey(string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $value)), 'UTF-8');
    }

    public static function normalizeNameForComparison(string $value): string
    {
        $cleaned = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $value);

        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $cleaned)), 'UTF-8');
    }

    public static function normalizePmaNumberForComparison(?string $value): ?string
    {
        $optional = PmaStringNormalizer::optionalString($value);

        if ($optional === null) {
            return null;
        }

        return mb_strtolower(trim((string) preg_replace('/\s+/', '', $optional)), 'UTF-8');
    }

    /**
     * @return array{isCompound: bool, tokens: list<string>}
     */
    public static function analyzeCompoundReference(string $literal): array
    {
        $trimmed = self::normalizeLiteral($literal);

        if ($trimmed === '') {
            return ['isCompound' => false, 'tokens' => []];
        }

        $hasExplicitDelimiter = preg_match('/[\r\n,;+&|]/', $trimmed) === 1
            || preg_match('/\s+\/\s+/', $trimmed) === 1
            || preg_match('/\b(?:and|or|to|thru|through|also|alt)\b/i', $trimmed) === 1
            || preg_match('/\([^)]*\d[^)]*\)/', $trimmed) === 1;

        $hasCompoundSlash = false;

        if (! $hasExplicitDelimiter && str_contains($trimmed, '/')) {
            $slashParts = array_values(array_filter(
                array_map('trim', explode('/', $trimmed)),
                static fn (string $part): bool => $part !== '',
            ));

            if (count($slashParts) >= 3) {
                $hasCompoundSlash = true;
            } elseif (count($slashParts) === 2) {
                [$left, $right] = $slashParts;
                $leftIsYearSuffix = preg_match('/(?:^|[-_\s])(?:19|20)\d{2}$/', $left) === 1;
                $rightIsPureDigits = preg_match('/^\d+$/', $right) === 1;

                if (! ($leftIsYearSuffix && $rightIsPureDigits)) {
                    $leftHasDigits = preg_match('/\d/', $left) === 1;
                    $rightHasDigits = preg_match('/\d/', $right) === 1;

                    if ($leftHasDigits && $rightHasDigits) {
                        $hasCompoundSlash = true;
                    }
                }
            }
        }

        if (! $hasExplicitDelimiter && ! $hasCompoundSlash) {
            return ['isCompound' => false, 'tokens' => []];
        }

        $flattened = (string) preg_replace('/[()]/', ' ', $trimmed);
        $rawParts = preg_split(
            '/(?:[\r\n,;+&|]+|\s+\/\s+|\s+\b(?:and|or|to|thru|through|also|alt)\b\s+|\/)/i',
            $flattened,
            -1,
            PREG_SPLIT_NO_EMPTY,
        );

        $tokens = [];

        if (is_array($rawParts)) {
            foreach ($rawParts as $part) {
                $normalizedToken = self::normalizeControlNumberKey(trim($part, " \t\n\r\0\x0B.:-"));

                if ($normalizedToken !== '' && preg_match('/[a-z0-9]/i', $normalizedToken) === 1) {
                    $tokens[$normalizedToken] = $normalizedToken;
                }
            }
        }

        return [
            'isCompound' => true,
            'tokens' => array_values($tokens),
        ];
    }

    /**
     * @param  array<string, string>  $errors
     */
    private static function validateDatePair(
        string $field,
        string $label,
        ?string $dateValue,
        bool $isUnknown,
        array &$errors,
    ): void {
        $normalizedDate = PmaStringNormalizer::optionalString($dateValue);

        if ($isUnknown) {
            if ($normalizedDate !== null) {
                $errors[$field] = "{$label} must be blank when marked as unknown.";
            }

            return;
        }

        if ($normalizedDate === null) {
            $errors[$field] = "Provide the {$label} or mark it explicitly as unknown.";

            return;
        }

        if (! self::isValidDateString($normalizedDate)) {
            $errors[$field] = "{$label} must be a valid calendar date (YYYY-MM-DD).";
        }
    }

    public static function isValidDateString(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'UTC');

        return $parsed !== null && $parsed->format('Y-m-d') === $value;
    }

    private static function containsUrlOrUnsafeScheme(string $value): bool
    {
        if (filter_var($value, FILTER_VALIDATE_URL) !== false) {
            return true;
        }

        if (preg_match('/(?:https?|ftp|file):\/\//i', $value) === 1) {
            return true;
        }

        if (preg_match('/^www\.\S+/i', $value) === 1) {
            return true;
        }

        return self::hasUnsafeUriScheme($value);
    }

    public static function isBareUrlOrUnsafeText(string $value): bool
    {
        if (filter_var($value, FILTER_VALIDATE_URL) !== false) {
            return true;
        }

        if (preg_match('/^(?:https?|ftp|file):\/\/\S+$/i', $value) === 1) {
            return true;
        }

        if (preg_match('/^www\.\S+$/i', $value) === 1) {
            return true;
        }

        if (self::hasUnsafeUriScheme($value)) {
            return true;
        }

        $withoutUrls = trim((string) preg_replace('/(?:https?|ftp|file):\/\/\S+|www\.\S+/i', '', $value));
        $remainingLettersOrDigits = trim((string) preg_replace('/[\s\-_:;,.\/|]+/', '', $withoutUrls));

        return $withoutUrls !== $value && mb_strlen($remainingLettersOrDigits, 'UTF-8') < 10;
    }

    public static function hasUnsafeUriScheme(string $value): bool
    {
        $withoutControlChars = (string) preg_replace('/[\x00-\x1F\x7F]+/', '', $value);
        $collapsed = (string) preg_replace('/\s+/', '', $withoutControlChars);

        if (preg_match('/^(?:javascript|vbscript|data|file|blob|about):/i', $collapsed) === 1) {
            return true;
        }

        if (preg_match('/(?:^|\s)(?:javascript|vbscript|data|file|blob|about):/i', $withoutControlChars) === 1) {
            return true;
        }

        if (preg_match('/^([a-z][a-z0-9+.-]*):\/\//i', trim($withoutControlChars), $matches) === 1) {
            $scheme = strtolower($matches[1]);

            return ! in_array($scheme, ['http', 'https'], true);
        }

        return false;
    }

    public static function isPlaceholderValue(string $value): bool
    {
        $cleaned = trim($value, " \t\n\r\0\x0B.,;!?-_#/");

        if ($cleaned === '' || preg_match('/[a-z0-9]/i', $cleaned) !== 1) {
            return true;
        }

        return preg_match(
            '/^(?:pending(?:\s+(?:id|ref|reference|number|control))?|placeholder|unassigned|null|nil|blank|empty|same|ditto|tbd|tba|tbc|n\/a|na|none|none\s+yet|not\s+yet|not\s+(?:applicable|available|assigned|confirmed|provided)|unknown|missing|guess|just\s+a\s+guess|unconfirmed|unverified|uncertain)$/i',
            $cleaned,
        ) === 1;
    }

    private static function alphanumericLower(string $value): string
    {
        return mb_strtolower((string) preg_replace('/[^a-z0-9]/i', '', $value), 'UTF-8');
    }
}
