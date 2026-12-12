<?php

namespace App\Enums;

enum AccountVerificationPermittedUse: string
{
    case SinglePasswordSetup = 'single_password_setup';

    public function allowsPasswordSetup(): bool
    {
        return match ($this) {
            self::SinglePasswordSetup => true,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::SinglePasswordSetup => 'Single-use password setup',
        };
    }
}
