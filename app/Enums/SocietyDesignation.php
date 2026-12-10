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
}
