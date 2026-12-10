<?php

namespace App\Enums;

enum LegacyDiscrepancyDispositionStatus: string
{
    case Open = 'open';
    case AcceptedSourceGap = 'accepted_source_gap';
    case RequiresExternalAdjudication = 'requires_external_adjudication';
    case Resolved = 'resolved';
}
