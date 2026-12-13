<?php

namespace App\Enums;

enum RecoveryRehearsalStatus: string
{
    case Captured = 'captured';
    case Restoring = 'restoring';
    case Verified = 'verified';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Captured => 'Bundle Captured',
            self::Restoring => 'Restoring',
            self::Verified => 'Restored & Verified',
            self::Failed => 'Failed',
        };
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
