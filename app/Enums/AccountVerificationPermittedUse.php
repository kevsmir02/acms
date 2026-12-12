<?php

namespace App\Enums;

enum AccountVerificationPermittedUse: string
{
    case SinglePasswordSetup = 'single_password_setup';
    case SinglePasswordReset = 'single_password_reset';

    public function allowsPasswordSetup(): bool
    {
        return $this === self::SinglePasswordSetup;
    }

    public function allowsPasswordReset(): bool
    {
        return $this === self::SinglePasswordReset;
    }

    public function allowsPurpose(AccountVerificationPurpose $purpose): bool
    {
        return match ($purpose) {
            AccountVerificationPurpose::AccountActivation => $this === self::SinglePasswordSetup,
            AccountVerificationPurpose::AccountRecovery => $this === self::SinglePasswordReset,
        };
    }

    public static function forPurpose(AccountVerificationPurpose $purpose): self
    {
        return match ($purpose) {
            AccountVerificationPurpose::AccountActivation => self::SinglePasswordSetup,
            AccountVerificationPurpose::AccountRecovery => self::SinglePasswordReset,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::SinglePasswordSetup => 'Single-use password setup',
            self::SinglePasswordReset => 'Single-use password reset',
        };
    }
}
