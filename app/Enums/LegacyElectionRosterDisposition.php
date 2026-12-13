<?php

namespace App\Enums;

enum LegacyElectionRosterDisposition: string
{
    case Preserved = 'preserved';
    case Absent = 'absent';

    public function label(): string
    {
        return match ($this) {
            self::Preserved => 'Historical Roster Preserved',
            self::Absent => 'Absent Year Roster (Not Substituted)',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $disposition): string => $disposition->value,
            self::cases(),
        );
    }
}
