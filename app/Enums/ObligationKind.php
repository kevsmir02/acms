<?php

namespace App\Enums;

enum ObligationKind: string
{
    case AnnualDues = 'annual_dues';
    case NewMember = 'new_member';
    case SpecialAssessment = 'special_assessment';
    case HistoricalBalance = 'historical_balance';

    public static function fromFeeScheduleKind(FeeScheduleKind $kind): self
    {
        return match ($kind) {
            FeeScheduleKind::AnnualDues => self::AnnualDues,
            FeeScheduleKind::NewMember => self::NewMember,
            FeeScheduleKind::SpecialAssessment => self::SpecialAssessment,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::AnnualDues => 'Annual Dues',
            self::NewMember => 'New Member',
            self::SpecialAssessment => 'Special Assessment',
            self::HistoricalBalance => 'Historical Balance',
        };
    }

    public function isDuesAssessment(): bool
    {
        return match ($this) {
            self::AnnualDues, self::NewMember => true,
            self::SpecialAssessment, self::HistoricalBalance => false,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $case): string => $case->value,
            self::cases(),
        );
    }
}
