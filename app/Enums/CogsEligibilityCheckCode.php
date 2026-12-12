<?php

namespace App\Enums;

enum CogsEligibilityCheckCode: string
{
    case MemberStanding = 'member_standing';
    case PeriodDues = 'period_dues';
    case OlderArrears = 'older_arrears';
    case ApprovedPaymentProofs = 'approved_payment_proofs';
    case VerifiedPrcLicence = 'verified_prc_licence';

    public function label(): string
    {
        return match ($this) {
            self::MemberStanding => 'Member Standing',
            self::PeriodDues => 'Target Fiscal Period Dues',
            self::OlderArrears => 'Older Arrears & Prior Balances',
            self::ApprovedPaymentProofs => 'Approved Payment Proofs',
            self::VerifiedPrcLicence => 'Verified PRC Licence',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $case): string => $case->value,
            self::cases(),
        );
    }
}
