<?php

namespace App\Enums;

enum MemberObligationDisplayStatus: string
{
    case Unpaid = 'unpaid';
    case AwaitingReview = 'awaiting_review';
    case Declined = 'declined';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Unpaid',
            self::AwaitingReview => 'Awaiting Review',
            self::Declined => 'Declined',
            self::Paid => 'Paid',
        };
    }
}
