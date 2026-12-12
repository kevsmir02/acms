<?php

namespace App\Enums;

enum ElectionVoterRollVersionStatus: string
{
    case Draft = 'draft';
    case Frozen = 'frozen';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Frozen => 'Frozen',
        };
    }
}
