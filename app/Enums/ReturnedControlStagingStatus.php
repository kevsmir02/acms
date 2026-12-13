<?php

namespace App\Enums;

enum ReturnedControlStagingStatus: string
{
    case StagedForReview = 'staged_for_review';
    case Held = 'held';
    case Retired = 'retired';

    public function label(): string
    {
        return match ($this) {
            self::StagedForReview => 'Staged for review',
            self::Held => 'Held for resolution',
            self::Retired => 'Retired (erroneous/superseded)',
        };
    }
}
