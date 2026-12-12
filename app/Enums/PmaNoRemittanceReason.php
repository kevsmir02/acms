<?php

namespace App\Enums;

enum PmaNoRemittanceReason: string
{
    case ExemptMembershipClassification = 'exempt_membership_classification';
    case ApprovedPmaDuesExemption = 'approved_pma_dues_exemption';
    case OtherEvidencedException = 'other_evidenced_exception';

    public function label(): string
    {
        return match ($this) {
            self::ExemptMembershipClassification => 'Exempt membership classification (e.g., Life / Emeritus)',
            self::ApprovedPmaDuesExemption => 'Approved PMA dues exemption',
            self::OtherEvidencedException => 'Other evidenced no-remittance exception',
        };
    }
}
