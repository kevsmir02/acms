<?php

namespace App\Enums;

enum ReturnedControlBatchApplyOutcome: string
{
    case Applied = 'applied';
    case Unchanged = 'unchanged';
    case Conflicted = 'conflicted';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Applied => 'Applied',
            self::Unchanged => 'Unchanged',
            self::Conflicted => 'Conflicted',
            self::Failed => 'Failed',
        };
    }
}
