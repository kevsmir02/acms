<?php

namespace App\Enums;

enum PmaRemittanceCoverageRole: string
{
    case InitialCoverage = 'initial_coverage';
    case AdjustmentCoverage = 'adjustment_coverage';

    public function label(): string
    {
        return match ($this) {
            self::InitialCoverage => 'Initial coverage',
            self::AdjustmentCoverage => 'Adjustment coverage',
        };
    }
}
