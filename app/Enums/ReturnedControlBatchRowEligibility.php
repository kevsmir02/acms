<?php

namespace App\Enums;

enum ReturnedControlBatchRowEligibility: string
{
    case ReadyForReview = 'ready_for_review';
    case Held = 'held';
    case Unsupported = 'unsupported';

    public function label(): string
    {
        return match ($this) {
            self::ReadyForReview => 'Ready for review',
            self::Held => 'Held for resolution',
            self::Unsupported => 'Unsupported row',
        };
    }
}
