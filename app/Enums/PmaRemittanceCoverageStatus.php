<?php

namespace App\Enums;

enum PmaRemittanceCoverageStatus: string
{
    case Reconciled = 'reconciled';
    case HeldForPmaFinance = 'held_for_pma_finance';

    public function label(): string
    {
        return match ($this) {
            self::Reconciled => 'Reconciled',
            self::HeldForPmaFinance => 'Held for PMA/Finance',
        };
    }
}
