<?php

namespace App\Enums;

enum MemberStanding: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Resigned = 'resigned';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $standing): string => $standing->value,
            self::cases(),
        );
    }

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Inactive => 'Inactive',
            self::Resigned => 'Resigned',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            static fn (self $standing): array => [
                'value' => $standing->value,
                'label' => $standing->label(),
            ],
            self::cases(),
        );
    }
}
