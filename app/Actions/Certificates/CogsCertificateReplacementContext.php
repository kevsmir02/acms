<?php

namespace App\Actions\Certificates;

use App\Enums\CogsCertificateDispositionReasonCategory;
use App\Models\CogsCertificate;

final readonly class CogsCertificateReplacementContext
{
    public function __construct(
        public CogsCertificate $targetCertificate,
        public CogsCertificateDispositionReasonCategory $reasonCategory,
        public string $dispositionReason,
        public string $authorityReference,
        public string $evidenceSummary,
    ) {}
}
