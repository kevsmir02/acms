<?php

namespace App\Enums;

enum PmaFilingKind: string
{
    case Original = 'original';
    case ExternalAdjustment = 'external_adjustment';

    public function label(): string
    {
        return match ($this) {
            self::Original => 'Original filing',
            self::ExternalAdjustment => 'External adjustment',
        };
    }
}
