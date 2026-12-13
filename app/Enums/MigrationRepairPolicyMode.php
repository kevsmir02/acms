<?php

namespace App\Enums;

enum MigrationRepairPolicyMode: string
{
    case PreWriteRollbackAvailable = 'pre_write_rollback_available';
    case ForwardRepairDefault = 'forward_repair_default';

    public function label(): string
    {
        return match ($this) {
            self::PreWriteRollbackAvailable => 'Pre-Write Rollback Available (Zero Operational Writes)',
            self::ForwardRepairDefault => 'Forward Repair Default (Operational Writes Occurred)',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $mode): string => $mode->value,
            self::cases(),
        );
    }
}
