<?php

namespace App\Support\Pma;

class PmaAdjustmentValidator
{
    /**
     * @return array<string, string>
     */
    public static function validate(
        ?int $amendsFilingId,
        ?string $adjustmentAuthorityReference,
        ?string $adjustmentReason,
    ): array {
        $errors = [];

        if ($amendsFilingId === null || $amendsFilingId <= 0) {
            $errors['amends_filing_id'] = 'Select the original or prior Filed PMA remittance report that this external adjustment amends.';
        }

        $normalizedAuthority = PmaStringNormalizer::optionalString($adjustmentAuthorityReference);

        if ($normalizedAuthority === null) {
            $errors['adjustment_authority_reference'] = 'Provide the external authority or PMA acknowledgment reference proving this adjustment.';
        } elseif (mb_strlen($normalizedAuthority, 'UTF-8') > 500) {
            $errors['adjustment_authority_reference'] = 'Adjustment authority reference must not exceed 500 characters.';
        } elseif (self::isBareUrlOrUnsafeScheme($normalizedAuthority)) {
            $errors['adjustment_authority_reference'] = 'Name the external authority document or PMA notice rather than supplying a bare URL.';
        } elseif (mb_strlen($normalizedAuthority, 'UTF-8') < 5 || self::isPlaceholderOrGuess($normalizedAuthority)) {
            $errors['adjustment_authority_reference'] = 'Provide a verifiable external authority reference rather than a placeholder or unconfirmed guess.';
        }

        $normalizedReason = PmaStringNormalizer::optionalString($adjustmentReason);

        if ($normalizedReason === null) {
            $errors['adjustment_reason'] = 'Explain why this external adjustment was filed.';
        } elseif (mb_strlen($normalizedReason, 'UTF-8') > 2000) {
            $errors['adjustment_reason'] = 'Adjustment reason must not exceed 2000 characters.';
        } elseif (self::isBareUrlOrUnsafeScheme($normalizedReason)) {
            $errors['adjustment_reason'] = 'Describe the adjustment basis rather than supplying a bare URL.';
        } elseif (mb_strlen($normalizedReason, 'UTF-8') < 10 || self::isPlaceholderOrGuess($normalizedReason)) {
            $errors['adjustment_reason'] = 'Provide at least 10 characters explaining the evidenced adjustment basis rather than a placeholder or guess.';
        }

        return $errors;
    }

    private static function isBareUrlOrUnsafeScheme(string $value): bool
    {
        $collapsed = trim((string) preg_replace('/\s+/', ' ', $value));

        if (filter_var($collapsed, FILTER_VALIDATE_URL) !== false) {
            return true;
        }

        if (preg_match('/^(?:https?|ftp|file):\/\/\S+$/i', $collapsed) === 1) {
            return true;
        }

        if (preg_match('/^www\.\S+$/i', $collapsed) === 1) {
            return true;
        }

        $withoutControlChars = (string) preg_replace('/[\x00-\x1F\x7F]+/', '', $collapsed);

        return preg_match('/(?:^|\s)(?:javascript|vbscript|data|file|blob|about):/i', $withoutControlChars) === 1;
    }

    private static function isPlaceholderOrGuess(string $value): bool
    {
        $cleaned = trim($value, " \t\n\r\0\x0B.,;!?-_#/");

        if ($cleaned === '' || preg_match('/[a-z0-9]/i', $cleaned) !== 1) {
            return true;
        }

        return preg_match(
            '/^(?:tbd|tba|tbc|n\/a|na|none|nil|null|unknown|pending|placeholder|guess|unconfirmed|unverified|uncertain|assumed|test|misc)$/i',
            $cleaned,
        ) === 1;
    }
}
