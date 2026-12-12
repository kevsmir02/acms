<?php

namespace App\Enums;

enum CogsCertificateDispositionType: string
{
    case Replaced = 'replaced';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Replaced => 'Superseded (Replaced)',
            self::Withdrawn => 'Withdrawn',
        };
    }
}
