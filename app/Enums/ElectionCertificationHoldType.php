<?php

namespace App\Enums;

enum ElectionCertificationHoldType: string
{
    case UnresolvedTie = 'unresolved_tie';
    case Protest = 'protest';
    case RecountPending = 'recount_pending';

    public function label(): string
    {
        return match ($this) {
            self::UnresolvedTie => 'Unresolved Seat-Boundary Tie',
            self::Protest => 'Election Protest / Challenge',
            self::RecountPending => 'Recount / Tally Review Hold',
        };
    }
}
