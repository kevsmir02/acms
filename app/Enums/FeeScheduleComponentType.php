<?php

namespace App\Enums;

enum FeeScheduleComponentType: string
{
    case PmaDues = 'pma_dues';
    case AcmsDues = 'acms_dues';
    case MutualAidDues = 'mutual_aid_dues';
    case AdditionalFee = 'additional_fee';

    public function defaultLabel(): string
    {
        return match ($this) {
            self::PmaDues => 'PMA Dues',
            self::AcmsDues => 'ACMS Dues',
            self::MutualAidDues => 'Mutual Aid Dues',
            self::AdditionalFee => 'Additional Fee',
        };
    }

    public function isAnnualDuesComponent(): bool
    {
        return match ($this) {
            self::PmaDues, self::AcmsDues, self::MutualAidDues => true,
            self::AdditionalFee => false,
        };
    }

    /** @return list<self> */
    public static function annualDuesCases(): array
    {
        return [
            self::PmaDues,
            self::AcmsDues,
            self::MutualAidDues,
        ];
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
