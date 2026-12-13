<?php

namespace App\Enums;

enum LegacyMediaRunAction: string
{
    case Archived = 'archived';
    case Reused = 'reused';
    case HeldMissing = 'held_missing';
    case HeldWrongOwner = 'held_wrong_owner';
    case HeldConflictingOwner = 'held_conflicting_owner';
    case HeldUnbound = 'held_unbound';
    case RejectedCorrupt = 'rejected_corrupt';

    public function label(): string
    {
        return match ($this) {
            self::Archived => 'Archived',
            self::Reused => 'Reused (Idempotent Replay)',
            self::HeldMissing => 'Held (Absent Original)',
            self::HeldWrongOwner => 'Held (Wrong Owner)',
            self::HeldConflictingOwner => 'Held (Conflicting Owner)',
            self::HeldUnbound => 'Archived Unbound (Restricted)',
            self::RejectedCorrupt => 'Rejected (Corrupt Payload)',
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
