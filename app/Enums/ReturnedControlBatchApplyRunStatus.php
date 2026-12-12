<?php

namespace App\Enums;

enum ReturnedControlBatchApplyRunStatus: string
{
    case Running = 'running';
    case Completed = 'completed';
    case Interrupted = 'interrupted';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Running => 'Running',
            self::Completed => 'Completed',
            self::Interrupted => 'Interrupted',
            self::Failed => 'Failed',
        };
    }
}
