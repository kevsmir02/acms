<?php

namespace App\Enums;

enum ElectionCandidateStatus: string
{
    case Active = 'active';
    case Replaced = 'replaced';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Replaced => 'Replaced',
            self::Withdrawn => 'Withdrawn',
        };
    }
}
