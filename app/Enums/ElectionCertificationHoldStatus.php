<?php

namespace App\Enums;

enum ElectionCertificationHoldStatus: string
{
    case Open = 'open';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open (Blocks Certification)',
            self::Resolved => 'Resolved by Adjudication',
        };
    }
}
