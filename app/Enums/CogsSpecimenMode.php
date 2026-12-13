<?php

namespace App\Enums;

enum CogsSpecimenMode: string
{
    case SyntheticSpecimen = 'synthetic_specimen';

    public function label(): string
    {
        return match ($this) {
            self::SyntheticSpecimen => 'Synthetic Specimen (ART-03 / GATE-03 pending)',
        };
    }
}
