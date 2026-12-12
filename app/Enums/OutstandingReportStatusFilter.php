<?php

namespace App\Enums;

enum OutstandingReportStatusFilter: string
{
    case AllUnsettled = 'all_unsettled';
    case UnpaidOrDeclined = 'unpaid_or_declined';
    case AwaitingReview = 'awaiting_review';

    public function label(): string
    {
        return match ($this) {
            self::AllUnsettled => 'All Unsettled',
            self::UnpaidOrDeclined => 'Unpaid / Declined',
            self::AwaitingReview => 'Awaiting Review',
        };
    }

    public function matches(MemberObligationDisplayStatus $state): bool
    {
        return match ($this) {
            self::AllUnsettled => $state !== MemberObligationDisplayStatus::Paid
                && $state !== MemberObligationDisplayStatus::NoPaymentDue,
            self::UnpaidOrDeclined => $state === MemberObligationDisplayStatus::Unpaid
                || $state === MemberObligationDisplayStatus::Declined,
            self::AwaitingReview => $state === MemberObligationDisplayStatus::AwaitingReview,
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
            ],
            self::cases(),
        );
    }
}
