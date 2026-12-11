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
        } elseif (self::merelyRepeatsIdentifiers($collapsedSource, $normalizedRequestReference, $filingReportReference)) {
            $errors['relationship_evidence_source'] = 'Name the source record or document rather than repeating an identifier.';
        } elseif (self::looksLikeSimilarityOrGuessOnly($collapsedSource)) {
            $errors['relationship_evidence_source'] = 'Name an identifiable source record rather than relying on identifier similarity or an unconfirmed assumption.';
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
        } elseif (self::looksLikeSimilarityOrGuessOnly($collapsedBasis)) {
            $errors['relationship_evidence_basis'] = 'Identifier similarity or unconfirmed assumptions cannot establish a link; cite verifiable evidence from an identifiable source.';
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
        return trim((string) preg_replace('/\s+/', ' ', $value));
    }

    public static function canonicalRequestReference(string $value): string
    {
        return mb_strtolower(self::normalizeRequestReference($value), 'UTF-8');
    }

    public static function normalizeOptionalString(?string $value): ?string
    {
        return PmaStringNormalizer::optionalString($value);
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

    private static function looksLikeSimilarityOrGuessOnly(string $value): bool
    {
        $patterns = [
            '/\b(?:look(?:s|ed|ing)?|seem(?:s|ed|ing)?|appear(?:s|ed|ing)?|sound(?:s|ed|ing)?)\s+(?:very\s+|pretty\s+|quite\s+)?(?:similar|alike|identical|close|related)\b/i',
            '/\b(?:similar|matching|shared|common|same)\s+(?:identifier|identifiers|id|ids|reference|references|ref|refs|number|numbers|code|codes|prefix|prefixes|format|pattern|naming|sequence|series)\b/i',
            '/\b(?:based\s+on\s+(?:identifier\s+|reference\s+)?similarity|by\s+similarity|similarity\s+(?:alone|only))\b/i',
            '/\b(?:looks?\s+like\s+(?:the\s+)?same|match(?:es|ed|ing)?\s+by\s+(?:name|prefix|format|pattern|number|code|identifier))\b/i',
            '/\b(?:assumed\s+match|tentative\s+match|unconfirmed\s+(?:match|link|relationship)|unverified\s+(?:match|link|relationship)|uncertain\s+(?:match|link|relationship)|by\s+guesswork|just\s+a\s+guess|probably\s+belongs?|possibly\s+belongs?|likely\s+belongs?|seems?\s+to\s+match|appears?\s+to\s+match)\b/i',
            '/^(?:similar\s+identifier|looks\s+similar|same\s+prefix|assumed\s+match|uncertain|unverified|unconfirmed|guess)$/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $value) === 1) {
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
