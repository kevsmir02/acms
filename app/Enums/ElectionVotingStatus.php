<?php

namespace App\Enums;

enum ElectionVotingStatus: string
{
    case Disabled = 'disabled';

    public function label(): string
    {
        return match ($this) {
            self::Disabled => 'Live voting disabled',
        };
    }
}
