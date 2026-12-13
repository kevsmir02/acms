<?php

namespace App\Actions\Certificates;

use App\Models\CogsCertificate;
use App\Models\CogsCertificateRelease;

final readonly class ReleaseCogsCertificateResult
{
    public function __construct(
        public CogsCertificate $certificate,
        public CogsCertificateRelease $release,
        public bool $wasReplay,
    ) {}
}
