<?php

namespace App\Actions\Certificates;

use App\Models\CogsCertificate;

final readonly class IssueCogsCertificateResult
{
    public function __construct(
        public CogsCertificate $certificate,
        public bool $wasReplay,
    ) {}
}
