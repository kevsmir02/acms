<?php

namespace App\Actions\Certificates;

use App\Models\CogsCertificate;
use App\Models\CogsCertificateDisposition;

final readonly class ReplaceCogsCertificateResult
{
    public function __construct(
        public CogsCertificate $originalCertificate,
        public CogsCertificate $replacementCertificate,
        public CogsCertificateDisposition $disposition,
        public bool $wasReplay,
    ) {}
}
