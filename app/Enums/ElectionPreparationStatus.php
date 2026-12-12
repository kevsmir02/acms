<?php

namespace App\Enums;

enum ElectionPreparationStatus: string
{
    case Draft = 'draft';
    case Prepared = 'prepared';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Prepared => 'Prepared',
        };
    }
}
