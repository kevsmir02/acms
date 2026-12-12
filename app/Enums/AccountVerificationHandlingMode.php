<?php

namespace App\Enums;

enum AccountVerificationHandlingMode: string
{
    case SelfService = 'self_service';
    case Assisted = 'assisted';

    public function label(): string
    {
        return match ($this) {
            self::SelfService => 'Self-service verified channel',
            self::Assisted => 'Assisted handling (helper-verified)',
        };
    }
}
