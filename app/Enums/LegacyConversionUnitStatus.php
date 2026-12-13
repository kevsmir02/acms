<?php

namespace App\Enums;

enum LegacyConversionUnitStatus: string
{
    case Pending = 'pending';
    case Converted = 'converted';
    case Reused = 'reused';
    case Held = 'held';
    case Excluded = 'excluded';
    case Failed = 'failed';

    public function hasLinkedTarget(): bool
    {
        return in_array($this, [self::Converted, self::Reused], true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $status): string => $status->value,
            self::cases(),
        );
    }
}
