<?php

namespace App\Enums;

enum CogsEligibilityOverallStatus: string
{
    case ClearedForEligibility = 'cleared';
    case RequiresReview = 'requires_review';
    case NotEligible = 'not_eligible';

    public function staffLabel(): string
    {
        return match ($this) {
            self::ClearedForEligibility => 'Eligible (All checks satisfied)',
            self::RequiresReview => 'Requires staff review',
            self::NotEligible => 'Not eligible',
        };
    }

    public function memberLabel(): string
    {
        return match ($this) {
            self::ClearedForEligibility => 'Eligibility requirements met',
            self::RequiresReview => 'Pending staff review',
            self::NotEligible => 'Action required',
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
