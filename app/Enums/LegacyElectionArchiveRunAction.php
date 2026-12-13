<?php

namespace App\Enums;

enum LegacyElectionArchiveRunAction: string
{
    case Preserved = 'preserved';
    case Reused = 'reused';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Preserved => 'Preserved Under Custody',
            self::Reused => 'Reused Unchanged Archive',
            self::Rejected => 'Rejected by Guard',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $action): string => $action->value,
            self::cases(),
        );
    }
}
