<?php

namespace App\Enums;

enum PaymentSubmitterRole: string
{
    case Member = 'member';
    case StaffOnBehalf = 'staff_on_behalf';

    public function label(): string
    {
        return match ($this) {
            self::Member => 'Member',
            self::StaffOnBehalf => 'Staff on Behalf',
        };
    }
}
