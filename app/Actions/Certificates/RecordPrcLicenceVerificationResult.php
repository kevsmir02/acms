<?php

namespace App\Actions\Certificates;

use App\Models\PrcLicenceVerification;

final readonly class RecordPrcLicenceVerificationResult
{
    public function __construct(
        public PrcLicenceVerification $verification,
        public bool $wasReplay,
    ) {}
}
