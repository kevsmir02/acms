<?php

namespace App\Support\LegacyStaging;

final class LegacyPayloadSanitizer
{
    public const string REDACTED_VALUE = '[REDACTED]';

    /**
     * @var list<string>
     */
    private const array CREDENTIAL_KEY_PATTERNS = [
        'password',
        'passwd',
        'passhash',
        'pass_hash',
        'secret',
        'token',
        'credential',
        'private_key',
        'api_key',
        'auth_key',
        'salt',
    ];

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function redactForStorage(array $payload): array
    {
        $redacted = [];

        foreach ($payload as $key => $value) {
            if (self::isCredentialKey($key)) {
                $redacted[$key] = self::REDACTED_VALUE;

                continue;
            }

            if (is_array($value)) {
                $redacted[$key] = self::redactNestedValue($value);

                continue;
            }

            $redacted[$key] = $value;
        }

        return $redacted;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function stripCredentials(array $payload): array
    {
        $sanitized = [];

        foreach ($payload as $key => $value) {
            if (self::isCredentialKey($key)) {
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = self::stripNestedValue($value);

                continue;
            }

            $sanitized[$key] = $value;
        }

        return $sanitized;
    }

    public static function isCredentialKey(string $key): bool
    {
        $normalized = strtolower(trim($key));

        if ($normalized === 'pass') {
            return true;
        }

        foreach (self::CREDENTIAL_KEY_PATTERNS as $pattern) {
            if (str_contains($normalized, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int|string, mixed>  $value
     * @return array<int|string, mixed>
     */
    private static function redactNestedValue(array $value): array
    {
        $result = [];

        foreach ($value as $nestedKey => $nestedValue) {
            if (is_string($nestedKey) && self::isCredentialKey($nestedKey)) {
                $result[$nestedKey] = self::REDACTED_VALUE;

                continue;
            }

            $result[$nestedKey] = is_array($nestedValue)
                ? self::redactNestedValue($nestedValue)
                : $nestedValue;
        }

        return $result;
    }

    /**
     * @param  array<int|string, mixed>  $value
     * @return array<int|string, mixed>
     */
    private static function stripNestedValue(array $value): array
    {
        $result = [];

        foreach ($value as $nestedKey => $nestedValue) {
            if (is_string($nestedKey) && self::isCredentialKey($nestedKey)) {
                continue;
            }

            $result[$nestedKey] = is_array($nestedValue)
                ? self::stripNestedValue($nestedValue)
                : $nestedValue;
        }

        return $result;
    }
}
