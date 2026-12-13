<?php

namespace App\Enums;

enum ElectionVoterContactChannelStatus: string
{
    case NotAssessed = 'not_assessed';
    case MemberVerified = 'member_verified';
    case Unverified = 'unverified';
    case SecretaryManaged = 'secretary_managed';

    public function label(): string
    {
        return match ($this) {
            self::NotAssessed => 'Not assessed',
            self::MemberVerified => 'Verified direct member channel',
            self::Unverified => 'Unverified contact',
            self::SecretaryManaged => 'Secretary-managed contact (no delegation)',
        };
    }
}
