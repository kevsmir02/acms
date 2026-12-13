<?php

namespace App\Support\Accounts;

use App\Models\Member;
use Illuminate\Validation\ValidationException;

final class MemberPasswordPolicy
{
    public static function assertIndependentOfMemberIdentifiers(string $password, Member $member): void
    {
        $normalizedPassword = self::normalizeToken($password);

        foreach ([$member->pma_number, $member->prc_number] as $identifier) {
            if (! is_string($identifier) || trim($identifier) === '') {
                continue;
            }

            $normalizedIdentifier = self::normalizeToken($identifier);

            if (
                $normalizedIdentifier !== ''
                && (
                    $normalizedPassword === $normalizedIdentifier
                    || str_contains($normalizedPassword, $normalizedIdentifier)
                )
            ) {
                throw ValidationException::withMessages([
                    'password' => 'Password must be independent of your member PMA and PRC numbers.',
                ]);
            }
        }
    }

    private static function normalizeToken(string $value): string
    {
        return strtolower((string) preg_replace('/[^a-z0-9]/i', '', $value));
    }
}
