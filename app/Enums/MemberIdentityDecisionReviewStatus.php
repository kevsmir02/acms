<?php

namespace App\Enums;

enum MemberIdentityDecisionReviewStatus: string
{
    case Approved = 'approved';
    case PendingReview = 'pending_review';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Approved => 'Approved',
            self::PendingReview => 'Pending review',
            self::Rejected => 'Rejected',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $case): string => $case->value,
            self::cases(),
        );
    }
}
