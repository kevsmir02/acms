<?php

namespace App\Enums;

enum PrcLicenceVerificationStatus: string
{
    case Verified = 'verified';
    case RequiresReview = 'requires_review';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Verified => 'Verified',
            self::RequiresReview => 'Requires review',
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

    /** @return list<array{value: string, label: string}> */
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
