<?php

namespace App\Enums;

enum PmaReturnedControlLinkageMode: string
{
    case EvidencedRemittance = 'evidenced_remittance';
    case EvidencedNoRemittance = 'evidenced_no_remittance';
    case UnlinkedPendingEvidence = 'unlinked_pending_evidence';

    public function label(): string
    {
        return match ($this) {
            self::EvidencedRemittance => 'Evidenced PMA filing or COGS request',
            self::EvidencedNoRemittance => 'Evidenced no-remittance exception',
            self::UnlinkedPendingEvidence => 'Unlinked (remittance evidence pending)',
        };
    }
}
