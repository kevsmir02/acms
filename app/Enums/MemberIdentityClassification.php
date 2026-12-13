<?php

namespace App\Enums;

enum MemberIdentityClassification: string
{
    case Unclassified = 'unclassified';
    case Placeholder = 'placeholder';
    case DualRole = 'dual_role';
    case CompetingIdentifier = 'competing_identifier';

    public function label(): string
    {
        return match ($this) {
            self::Unclassified => 'Unclassified',
            self::Placeholder => 'Placeholder',
            self::DualRole => 'Dual role (single person)',
            self::CompetingIdentifier => 'Competing identifier',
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

    /** @return list<string> */
    public static function decidableValues(): array
    {
        return [
            self::Placeholder->value,
            self::DualRole->value,
            self::CompetingIdentifier->value,
        ];
    }
}
