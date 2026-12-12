<?php

namespace App\Enums;

enum ReturnedControlBatchStatus: string
{
    case Staged = 'staged';

    public function label(): string
    {
        return match ($this) {
            self::Staged => 'Staged for inspection',
        };
    }
}
