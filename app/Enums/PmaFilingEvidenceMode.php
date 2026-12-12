<?php

namespace App\Enums;

enum PmaFilingEvidenceMode: string
{
    case PrivateArtifact = 'private_artifact';
    case ExternalReference = 'external_reference';

    public function label(): string
    {
        return match ($this) {
            self::PrivateArtifact => 'Private file in ACMS custody',
            self::ExternalReference => 'External custody reference',
        };
    }
}
