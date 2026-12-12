<?php

namespace App\Enums;

enum MemberObligationDisplayStatus: string
{
    case Unpaid = 'unpaid';
    case AwaitingReview = 'awaiting_review';
    case Declined = 'declined';
    case Paid = 'paid';
    case NoPaymentDue = 'no_payment_due';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Unpaid',
            self::AwaitingReview => 'Awaiting Review',
            self::Declined => 'Declined',
            self::Paid => 'Paid',
            self::NoPaymentDue => 'No Payment Due',
        };
    }
}
