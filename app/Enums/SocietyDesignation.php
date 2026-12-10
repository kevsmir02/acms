<?php

namespace App\Enums;

enum SocietyDesignation: string
{
    case PastPresident = 'Past President';
    case Officer = 'Officer';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $designation): string => $designation->value,
            self::cases(),
        );
    }

    /**
     * @param  array<array-key, mixed>  $designations
     * @return list<string>
     */
    public static function canonicalize(array $designations): array
    {
        $selected = array_filter(
            $designations,
            static fn (mixed $item): bool => is_string($item),
        );

        return array_values(array_filter(
            self::values(),
            static fn (string $allowed): bool => in_array($allowed, $selected, true),
        ));
    }
}
