<?php

namespace App\Enums;

enum LegacyDiscrepancyClassification: string
{
    case Unclassified = 'unclassified';
    case SourceGap = 'source_gap';
    case ConversionDefect = 'conversion_defect';
}
