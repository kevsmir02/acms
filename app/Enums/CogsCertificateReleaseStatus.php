<?php

namespace App\Enums;

enum CogsCertificateReleaseStatus: string
{
    case Released = 'released';

    public function label(): string
    {
        return match ($this) {
            self::Released => 'Released',
        };
    }
}
