<?php

namespace App\Support\Pma;

class CogsRequestLinkValidator
{
    /**
     * @return array<string, string>
     */
    public static function validate(
        string $requestReference,
        string $relationshipEvidenceSource,
        string $relationshipEvidenceBasis,
        ?string $externalCustodyReference,
        bool $relationshipConfirmed,
        ?string $filingReportReference = null,
    ): array {
        $errors = [];

        $normalizedRequestReference = self::normalizeRequestReference($requestReference);

        if ($normalizedRequestReference === '') {
            $errors['request_reference'] = 'Enter the COGS control-number request reference.';
        } elseif (mb_strlen($normalizedRequestReference, 'UTF-8') > 128) {
            $errors['request_reference'] = 'COGS control-number request reference must not exceed 128 characters.';
        } elseif (self::containsUrlOrUnsafeScheme($normalizedRequestReference)) {
            $errors['request_reference'] = 'Enter a COGS control-number request identifier, not a URL.';
        } elseif (self::isAmbiguousContainerOrDateOnlyReference($normalizedRequestReference)) {
            $errors['request_reference'] = 'Identify the specific logical COGS control-number request rather than a shared spreadsheet name, fiscal-year tab, or bare date alone.';
        } elseif (self::isPlaceholderOrNonIdentifierReference($normalizedRequestReference)) {
            $errors['request_reference'] = 'Enter a specific COGS control-number request identifier rather than a placeholder or unknown value.';
        }

        $trimmedSource = trim($relationshipEvidenceSource);
        $collapsedSource = trim((string) preg_replace('/\s+/', ' ', $trimmedSource));

        if ($collapsedSource === '') {
            $errors['relationship_evidence_source'] = 'Identify the authoritative source establishing this request relationship.';
        } elseif (mb_strlen($trimmedSource, 'UTF-8') > 255) {
            $errors['relationship_evidence_source'] = 'Relationship evidence source must not exceed 255 characters.';
        } elseif (self::isBareUrlOrUnsafeText($collapsedSource)) {
            $errors['relationship_evidence_source'] = 'Name a verifiable record or source rather than supplying a bare URL.';
        } elseif (mb_strlen($collapsedSource, 'UTF-8') < 5) {
            $errors['relationship_evidence_source'] = 'Enter at least 5 characters naming the source that links this request to the filing.';
        } elseif (self::sourceMerelyRepeatsIdentifiers($collapsedSource, $normalizedRequestReference, $filingReportReference)) {
            $errors['relationship_evidence_source'] = 'Name the source record or document rather than repeating an identifier.';
        } elseif (self::isNonAttributablePlaceholderOrUncertaintyOnly($collapsedSource)) {
            $errors['relationship_evidence_source'] = 'Name an identifiable source record rather than a placeholder or unconfirmed guess.';
        }

        $trimmedBasis = trim($relationshipEvidenceBasis);
        $collapsedBasis = trim((string) preg_replace('/\s+/', ' ', $trimmedBasis));

        if ($collapsedBasis === '') {
            $errors['relationship_evidence_basis'] = 'Describe the evidence linking this COGS control-number request to the filing.';
        } elseif (mb_strlen($trimmedBasis, 'UTF-8') > 2000) {
            $errors['relationship_evidence_basis'] = 'Relationship evidence basis must not exceed 2000 characters.';
        } elseif (self::isBareUrlOrUnsafeText($collapsedBasis)) {
            $errors['relationship_evidence_basis'] = 'Provide descriptive evidence of the relationship rather than a bare URL.';
        } elseif (mb_strlen($collapsedBasis, 'UTF-8') < 10) {
            $errors['relationship_evidence_basis'] = 'Enter at least 10 characters describing how this COGS request belongs to the filing.';
        } elseif (self::merelyRepeatsIdentifiers($collapsedBasis, $normalizedRequestReference, $filingReportReference)) {
            $errors['relationship_evidence_basis'] = 'Describe the supporting evidence for the relationship instead of merely repeating the request or filing reference.';
        } elseif (self::isNonAttributablePlaceholderOrUncertaintyOnly($collapsedBasis)) {
            $errors['relationship_evidence_basis'] = 'Provide verifiable supporting evidence rather than an unconfirmed guess or similarity-only claim.';
        }

        $normalizedExternalCustodyReference = self::normalizeOptionalString($externalCustodyReference);

        if ($normalizedExternalCustodyReference !== null) {
            if (mb_strlen($normalizedExternalCustodyReference, 'UTF-8') > 500) {
                $errors['external_custody_reference'] = 'External custody reference must not exceed 500 characters.';
            } elseif (self::hasUnsafeUriScheme($normalizedExternalCustodyReference)) {
                $errors['external_custody_reference'] = 'External custody reference cannot use an unsafe or unsupported URI scheme.';
            }
        }

        if (! $relationshipConfirmed) {
            $errors['relationship_confirmed'] = 'Confirm that supporting evidence establishes the relationship between this COGS control-number request and the filing.';
        }

        return $errors;
    }

    public static function normalizeRequestReference(string $value): string
    {
        return trim((string) preg_replace('/\s+/', ' ', trim($value)));
    }

    public static function normalizeRequestReferenceKey(string $value): string
    {
        return mb_strtolower(self::normalizeRequestReference($value), 'UTF-8');
    }

    public static function normalizeOptionalString(?string $value): ?string
    {
        return PmaStringNormalizer::optionalString($value);
    }

    public static function normalizeCustodyReferenceForComparison(?string $value): ?string
    {
        $normalized = self::normalizeOptionalString($value);

        if ($normalized === null) {
            return null;
        }

        $collapsed = trim((string) preg_replace('/\s+/', ' ', $normalized));

        if (preg_match('/^(https?):\/\/([^\/?#]+)([\/?#].*)?$/i', $collapsed, $matches) === 1) {
            $scheme = strtolower($matches[1]);
            $authority = $matches[2];
            $rest = $matches[3] ?? '';

            if (str_contains($authority, '@')) {
                [$userInfo, $hostPort] = explode('@', $authority, 2);
                $normalizedAuthority = $userInfo.'@'.strtolower($hostPort);
            } else {
                $normalizedAuthority = strtolower($authority);
            }

            return $scheme.'://'.$normalizedAuthority.$rest;
        }

        return $collapsed;
    }

    private static function isPlaceholderOrNonIdentifierReference(string $value): bool
    {
        $cleaned = trim($value, " \t\n\r\0\x0B.,;!?-_#/");

        if ($cleaned === '' || preg_match('/[a-z0-9]/i', $cleaned) !== 1) {
            return true;
        }

        if (self::isNonAttributablePlaceholderOrUncertaintyOnly($cleaned)) {
            return true;
        }

        return preg_match(
            '/^(?:pending(?:\s+(?:id|ref|reference|request|assignment))?|placeholder|unassigned|null|nil|blank|empty|same|ditto|to\s+be\s+(?:determined|assigned|confirmed|provided)|not\s+(?:applicable|available|assigned|confirmed|yet)|no\s+(?:id|ref|reference|request)|none\s+yet|not\s+yet|missing(?:\s+(?:id|ref|reference))?|unknown(?:\s+(?:id|ref|reference))?|tba|tbc)$/i',
            $cleaned,
        ) === 1;
    }

    private static function isAmbiguousContainerOrDateOnlyReference(string $value): bool
    {
        $collapsed = trim((string) preg_replace('/\s+/', ' ', $value));

        if (preg_match('/^(?:fy\s*)?\d{4}\s*[-–\/]\s*\d{2,4}$/iu', $collapsed) === 1) {
            return true;
        }

        if (preg_match('/^\d{4}[-–\/]\d{1,2}[-–\/]\d{1,2}$/u', $collapsed) === 1) {
            return true;
        }

        if (preg_match('/^\d{1,2}[-–\/]\d{1,2}[-–\/]\d{2,4}$/u', $collapsed) === 1) {
            return true;
        }

        $months = 'jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|jun(?:e)?|jul(?:y)?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?';

        if (preg_match('/^\d{1,2}[\s\-\/]+(?:'.$months.')[\s,\-\/]+\d{2,4}$/iu', $collapsed) === 1) {
            return true;
        }

        if (preg_match('/^(?:'.$months.')[\s\-\/]+\d{1,2}(?:,)?[\s\-\/]+\d{2,4}$/iu', $collapsed) === 1) {
            return true;
        }

        if (preg_match('/\.(?:xlsx|xls|csv|ods|gsheet)$/i', $collapsed) === 1) {
            return true;
        }

        if (preg_match('/^(?:pma\s+)?(?:shared\s+)?(?:request\s+for\s+)?cogs\s+(?:control[\s\-]+number\s+)?(?:request\s+)?(?:spreadsheet|sheet|workbook|file|tab)(?:\s+(?:fy\s*)?\d{4}\s*[-–\/]\s*\d{2,4})?$/iu', $collapsed) === 1) {
            return true;
        }

        if (preg_match('/^request\s+for\s+cogs\s+control\s+number(?:\s+(?:fy\s*)?\d{4}\s*[-–\/]\s*\d{2,4})?$/iu', $collapsed) === 1) {
            return true;
        }

        return false;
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

    private static function isBareUrlOrUnsafeText(string $value): bool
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

    private static function hasUnsafeUriScheme(string $value): bool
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

    private static function sourceMerelyRepeatsIdentifiers(
        string $source,
        string $requestReference,
        ?string $reportReference,
    ): bool {
        $alnumSource = self::alphanumericLower($source);
        $alnumRequest = self::alphanumericLower($requestReference);
        $alnumReport = $reportReference !== null ? self::alphanumericLower($reportReference) : '';

        if ($alnumSource === '') {
            return true;
        }

        if ($alnumRequest !== '' && $alnumSource === $alnumRequest) {
            return true;
        }

        if ($alnumReport !== '' && $alnumSource === $alnumReport) {
            return true;
        }

        if (
            $alnumRequest !== ''
            && $alnumReport !== ''
            && ($alnumSource === $alnumRequest.$alnumReport || $alnumSource === $alnumReport.$alnumRequest)
        ) {
            return true;
        }

        $stripped = $source;

        foreach (array_filter([$requestReference, $reportReference]) as $identifier) {
            $stripped = str_ireplace($identifier, ' ', $stripped);
        }

        $tokens = preg_split('/\s+/u', trim($stripped), -1, PREG_SPLIT_NO_EMPTY);

        if ($tokens === false || $tokens === []) {
            return true;
        }

        $alnumReferences = array_values(array_filter(
            [$alnumRequest, $alnumReport],
            static fn (string $reference): bool => $reference !== '',
        ));
        $leadInWords = ['ref', 'see', 're', 'id', 'no', 'for', 'and', 'or', 'the', 'via'];
        $sourceWordCount = 0;
        $sourceCharCount = 0;

        foreach ($tokens as $token) {
            if (preg_match('/\d/', $token) === 1 || preg_match('/[-\/_#:]/', $token) === 1) {
                continue;
            }

            $word = trim($token, ".,;!?\"'()[]{}");

            if ($word === '' || preg_match('/^\p{L}{2,}$/u', $word) !== 1) {
                continue;
            }

            $lowerWord = mb_strtolower($word, 'UTF-8');

            if (in_array($lowerWord, $leadInWords, true)) {
                continue;
            }

            if (mb_strlen($lowerWord, 'UTF-8') >= 6 && self::sharesAlphanumericStem($lowerWord, $alnumReferences)) {
                continue;
            }

            $sourceWordCount++;
            $sourceCharCount += mb_strlen($word, 'UTF-8');
        }

        return $sourceWordCount < 1 || $sourceCharCount < 5;
    }

    private static function merelyRepeatsIdentifiers(
        string $basis,
        string $requestReference,
        ?string $reportReference,
    ): bool {
        $alnumBasis = self::alphanumericLower($basis);
        $alnumRequest = self::alphanumericLower($requestReference);
        $alnumReport = $reportReference !== null ? self::alphanumericLower($reportReference) : '';

        if ($alnumBasis === '') {
            return true;
        }

        if ($alnumRequest !== '' && $alnumBasis === $alnumRequest) {
            return true;
        }

        if ($alnumReport !== '' && $alnumBasis === $alnumReport) {
            return true;
        }

        if (
            $alnumRequest !== ''
            && $alnumReport !== ''
            && ($alnumBasis === $alnumRequest.$alnumReport || $alnumBasis === $alnumReport.$alnumRequest)
        ) {
            return true;
        }

        $stripped = $basis;

        foreach (array_filter([$requestReference, $reportReference]) as $identifier) {
            $stripped = str_ireplace($identifier, ' ', $stripped);
        }

        $tokens = preg_split('/\s+/u', trim($stripped), -1, PREG_SPLIT_NO_EMPTY);

        if ($tokens === false || $tokens === []) {
            return true;
        }

        $alnumReferences = array_values(array_filter(
            [$alnumRequest, $alnumReport],
            static fn (string $reference): bool => $reference !== '',
        ));
        $proseWordCount = 0;
        $proseCharCount = 0;

        foreach ($tokens as $token) {
            if (preg_match('/\d/', $token) === 1 || preg_match('/[-\/_#:]/', $token) === 1) {
                continue;
            }

            $word = trim($token, ".,;!?\"'()[]{}");

            if ($word === '' || preg_match('/^\p{L}{2,}$/u', $word) !== 1) {
                continue;
            }

            $lowerWord = mb_strtolower($word, 'UTF-8');

            if (self::sharesAlphanumericStem($lowerWord, $alnumReferences)) {
                continue;
            }

            $proseWordCount++;
            $proseCharCount += mb_strlen($word, 'UTF-8');
        }

        return $proseWordCount < 2 || $proseCharCount < 10;
    }

    /**
     * @param  list<string>  $alnumReferences
     */
    private static function sharesAlphanumericStem(string $token, array $alnumReferences): bool
    {
        if (mb_strlen($token, 'UTF-8') < 4) {
            return false;
        }

        foreach ($alnumReferences as $reference) {
            if (str_starts_with($reference, $token) || str_starts_with($token, $reference)) {
                return true;
            }

            if (self::commonPrefixLength($token, $reference) >= 6) {
                return true;
            }
        }

        return false;
    }

    private static function commonPrefixLength(string $first, string $second): int
    {
        $limit = min(mb_strlen($first, 'UTF-8'), mb_strlen($second, 'UTF-8'));
        $matched = 0;

        for ($index = 0; $index < $limit; $index++) {
            if (mb_substr($first, $index, 1, 'UTF-8') !== mb_substr($second, $index, 1, 'UTF-8')) {
                break;
            }

            $matched++;
        }

        return $matched;
    }

    private static function isNonAttributablePlaceholderOrUncertaintyOnly(string $value): bool
    {
        $cleaned = trim($value, " \t\n\r\0\x0B.,;!?");

        $standalonePatterns = [
            '/^(?:similar\s+identifier|similar\s+reference|looks?\s+similar|same\s+prefix|assumed\s+match|tentative\s+match|unconfirmed(?:\s+(?:match|link|relationship))?|unverified(?:\s+(?:match|link|relationship))?|uncertain(?:\s+(?:match|link|relationship))?|guess|just\s+a\s+guess|by\s+guesswork|by\s+similarity|similarity\s+(?:alone|only)|tbd|n\/a|na|none|unknown)$/i',
        ];

        foreach ($standalonePatterns as $pattern) {
            if (preg_match($pattern, $cleaned) === 1) {
                return true;
            }
        }

        $explicitUncertaintyPatterns = [
            '/\b(?:by\s+similarity\s+(?:alone|only)|similarity\s+(?:alone|only)|based\s+on\s+(?:identifier\s+|reference\s+)?similarity\s+(?:alone|only))\b/i',
            '/\b(?:assumed\s+match|tentative\s+match|unconfirmed\s+(?:match|link|relationship)|unverified\s+(?:match|link|relationship)|uncertain\s+(?:match|link|relationship)|by\s+guesswork|just\s+a\s+guess)\b/i',
        ];

        foreach ($explicitUncertaintyPatterns as $pattern) {
            if (preg_match($pattern, $cleaned) === 1) {
                return true;
            }
        }

        return false;
    }

    private static function alphanumericLower(string $value): string
    {
        return mb_strtolower((string) preg_replace('/[^a-z0-9]/i', '', $value), 'UTF-8');
    }
}
