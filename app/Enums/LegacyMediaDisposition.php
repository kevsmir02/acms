<?php

namespace App\Enums;

enum LegacyMediaDisposition: string
{
    case Recovered = 'recovered';
    case Unbound = 'unbound';
    case AbsentOriginal = 'absent_original';
    case WrongOwner = 'wrong_owner';
    case ConflictingOwner = 'conflicting_owner';
    case CorruptPayload = 'corrupt_payload';

    public function label(): string
    {
        return match ($this) {
            self::Recovered => 'Recovered Original',
            self::Unbound => 'Archived Unbound (Restricted)',
            self::AbsentOriginal => 'Absent Original',
            self::WrongOwner => 'Wrong Owner (Restricted)',
            self::ConflictingOwner => 'Conflicting Owner (Restricted)',
            self::CorruptPayload => 'Corrupt Payload (Rejected)',
        };
    }

    public function isRetrievable(): bool
    {
        return $this === self::Recovered;
    }

    public function isRestricted(): bool
    {
        return ! $this->isRetrievable();
    }

    public function storesPrivateFile(): bool
    {
        return in_array($this, [
            self::Recovered,
            self::Unbound,
            self::WrongOwner,
            self::ConflictingOwner,
        ], true);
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
