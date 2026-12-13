<?php

namespace App\Enums;

enum PmaRemittanceCoverageHoldReason: string
{
    case ConflictingLifeRemittance = 'conflicting_life_remittance';
    case ConflictingExemptionRemittance = 'conflicting_exemption_remittance';
    case DuplicateCoverageConflict = 'duplicate_coverage_conflict';
    case AmountMismatchConflict = 'amount_mismatch_conflict';

    public function label(): string
    {
        return match ($this) {
            self::ConflictingLifeRemittance => 'Conflicting Life membership remittance row',
            self::ConflictingExemptionRemittance => 'Conflicting exemption and remittance row',
            self::DuplicateCoverageConflict => 'Duplicate coverage conflict',
            self::AmountMismatchConflict => 'Remittance amount mismatch',
        };
    }
}
