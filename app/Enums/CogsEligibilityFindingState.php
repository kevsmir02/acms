<?php

namespace App\Enums;

enum CogsEligibilityFindingState: string
{
    case Satisfied = 'satisfied';
    case Unsatisfied = 'unsatisfied';
    case Review = 'review';

    public function label(): string
    {
        return match ($this) {
            self::Satisfied => 'Satisfied',
            self::Unsatisfied => 'Not satisfied',
            self::Review => 'Requires review',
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
