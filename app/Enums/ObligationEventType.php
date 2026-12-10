<?php

namespace App\Enums;

enum ObligationEventType: string
{
    case ReviewFlagged = 'review_flagged';
    case ReviewDismissed = 'review_dismissed';
    case Revised = 'revised';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::ReviewFlagged => 'Flagged for Review',
            self::ReviewDismissed => 'Review Dismissed',
            self::Revised => 'Revised',
            self::Voided => 'Voided',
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
