<?php

namespace App\Enums;

enum ElectionVoterRollEventType: string
{
    case RollVersionCreated = 'roll_version_created';
    case EntryAdmitted = 'entry_admitted';
    case EntryHeldUnresolved = 'entry_held_unresolved';
    case EntryRemoved = 'entry_removed';
    case DraftEntryDeleted = 'draft_entry_deleted';
    case RollVersionFrozen = 'roll_version_frozen';

    public function label(): string
    {
        return match ($this) {
            self::RollVersionCreated => 'Roll Version Created',
            self::EntryAdmitted => 'Voter Admitted',
            self::EntryHeldUnresolved => 'Entry Held / Unresolved',
            self::EntryRemoved => 'Voter Removed from Roll',
            self::DraftEntryDeleted => 'Draft Entry Discarded',
            self::RollVersionFrozen => 'Roll Version Frozen',
        };
    }
}
