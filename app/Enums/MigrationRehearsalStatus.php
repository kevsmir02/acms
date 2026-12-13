<?php

namespace App\Enums;

enum MigrationRehearsalStatus: string
{
    case Running = 'running';
    case Interrupted = 'interrupted';
    case Completed = 'completed';
    case RolledBackPreWrite = 'rolled_back_pre_write';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Running => 'Running',
            self::Interrupted => 'Interrupted (Resumable)',
            self::Completed => 'Completed & Reconciled',
            self::RolledBackPreWrite => 'Rolled Back Pre-Write',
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
