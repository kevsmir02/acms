<?php

namespace App\Actions\Certificates;

use App\Models\CogsCertificate;
use App\Models\CogsCertificateDisposition;

final readonly class WithdrawCogsCertificateResult
{
    public function __construct(
        public CogsCertificate $certificate,
        public CogsCertificateDisposition $disposition,
        public bool $wasReplay,
    ) {}
}
