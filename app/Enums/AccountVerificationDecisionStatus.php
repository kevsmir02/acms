<?php

namespace App\Enums;

enum AccountVerificationDecisionStatus: string
{
    case Approved = 'approved';
    case Denied = 'denied';
    case Consumed = 'consumed';
    case Revoked = 'revoked';
    case Superseded = 'superseded';

    public function label(): string
    {
        return match ($this) {
            self::Approved => 'Approved',
            self::Denied => 'Denied',
            self::Consumed => 'Consumed',
            self::Revoked => 'Revoked',
            self::Superseded => 'Superseded',
        };
    }
}
