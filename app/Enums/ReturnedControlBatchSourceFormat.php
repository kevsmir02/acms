<?php

namespace App\Enums;

enum ReturnedControlBatchSourceFormat: string
{
    case Json = 'json';
    case Csv = 'csv';

    public function label(): string
    {
        return match ($this) {
            self::Json => 'Multi-tab JSON export',
            self::Csv => 'Multi-tab CSV export',
        };
    }
}
