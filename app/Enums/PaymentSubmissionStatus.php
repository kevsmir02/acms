<?php

namespace App\Enums;

enum PaymentSubmissionStatus: string
{
    case AwaitingReview = 'awaiting_review';
    case Declined = 'declined';
    case Confirmed = 'confirmed';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingReview => 'Awaiting Review',
            self::Declined => 'Declined',
            self::Confirmed => 'Confirmed',
        };
    }
}
