<?php

namespace App\Enums;

enum FeeScheduleKind: string
{
    case AnnualDues = 'annual_dues';
    case NewMember = 'new_member';
    case SpecialAssessment = 'special_assessment';

    public function label(): string
    {
        return match ($this) {
            self::AnnualDues => 'Annual Dues',
            self::NewMember => 'New Member',
            self::SpecialAssessment => 'Special Assessment',
        };
    }

    public function requiresFiscalYear(): bool
    {
        return match ($this) {
            self::AnnualDues, self::NewMember => true,
            self::SpecialAssessment => false,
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
