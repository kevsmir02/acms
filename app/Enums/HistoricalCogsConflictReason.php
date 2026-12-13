<?php

namespace App\Enums;

enum HistoricalCogsConflictReason: string
{
    case BlankControlNumber = 'blank_control_number';
    case InvalidControlNumber = 'invalid_control_number';
    case DuplicateControlInManifest = 'duplicate_control_in_manifest';
    case DuplicateControlExistingHistory = 'duplicate_control_existing_history';
    case DuplicateControlOperationalCogs = 'duplicate_control_operational_cogs';

    public function label(): string
    {
        return match ($this) {
            self::BlankControlNumber => 'Blank Control Number',
            self::InvalidControlNumber => 'Invalid Control Number',
            self::DuplicateControlInManifest => 'Duplicate Control Number (Within Manifest)',
            self::DuplicateControlExistingHistory => 'Duplicate Control Number (Existing Historical Record)',
            self::DuplicateControlOperationalCogs => 'Duplicate Control Number (Operational COGS)',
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
