<?php

namespace App\Enums;

enum LegacyConversionState: string
{
    case Unconverted = 'unconverted';
    case BlockedByDiscrepancy = 'blocked_by_discrepancy';
    case Converted = 'converted';
}
