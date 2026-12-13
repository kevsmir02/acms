<?php

namespace App\Enums;

enum LegacyElectionCustodyStatus: string
{
    case RestrictedCustody = 'restricted_custody';
    case SealedEvidenceOnly = 'sealed_evidence_only';

    public function label(): string
    {
        return match ($this) {
            self::RestrictedCustody => 'Restricted Custody (Aggregate Only)',
            self::SealedEvidenceOnly => 'Sealed Evidence Only (Custody Hold)',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $status): string => $status->value,
            self::cases(),
        );
    }
}
