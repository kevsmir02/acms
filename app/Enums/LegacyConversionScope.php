<?php

namespace App\Enums;

enum LegacyConversionScope: string
{
    case Members = 'members';
    case Obligations = 'obligations';
    case Payments = 'payments';
    case Media = 'media';
    case ElectionArchives = 'election_archives';

    public function label(): string
    {
        return match ($this) {
            self::Members => 'Approved Member History',
            self::Obligations => 'Obligations and Historical Balances',
            self::Payments => 'Supported Payment History',
            self::Media => 'Private Legacy Media Recovery',
            self::ElectionArchives => 'Restricted Historical Election Archives',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $scope): string => $scope->value,
            self::cases(),
        );
    }
}
