<?php

namespace App\Enums;

enum ElectionVoterRollEntryStatus: string
{
    case Admitted = 'admitted';
    case HeldUnresolved = 'held_unresolved';
    case Removed = 'removed';

    public function label(): string
    {
        return match ($this) {
            self::Admitted => 'Admitted',
            self::HeldUnresolved => 'Held / Unresolved',
            self::Removed => 'Removed',
        };
    }
}
