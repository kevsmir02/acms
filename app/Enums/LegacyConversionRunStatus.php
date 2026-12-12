<?php

namespace App\Enums;

enum LegacyConversionRunStatus: string
{
    case Running = 'running';
    case Interrupted = 'interrupted';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Running => 'Running',
            self::Interrupted => 'Interrupted',
            self::Completed => 'Completed',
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
