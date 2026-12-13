<?php

namespace App\Enums;

enum AccountVerificationPurpose: string
{
    case AccountActivation = 'account_activation';
    case AccountRecovery = 'account_recovery';

    public function label(): string
    {
        return match ($this) {
            self::AccountActivation => 'Account activation',
            self::AccountRecovery => 'Account recovery',
        };
    }
}
