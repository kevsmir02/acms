<?php

namespace App\Enums;

enum PaidAllocationCorrectionDisposition: string
{
    case ReallocateWrongYearObligation = 'reallocate_wrong_year_obligation';

    public function label(): string
    {
        return match ($this) {
            self::ReallocateWrongYearObligation => 'Reallocate wrong-year obligation (synthetic permitted)',
        };
    }

    public function requiresDifferentPeriod(): bool
    {
        return match ($this) {
            self::ReallocateWrongYearObligation => true,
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

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
            ],
            self::cases(),
        );
    }
}
