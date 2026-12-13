<?php

namespace App\Support\Elections;

use App\Models\CertifiedElectionResult;

final readonly class CertificationActionResult
{
    public function __construct(
        public CertifiedElectionResult $result,
        public bool $wasReplay,
    ) {}
}
