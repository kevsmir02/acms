<?php

namespace App\Actions\Finance;

use App\Models\PaidAllocationCorrection;

final readonly class PaidAllocationCorrectionResult
{
    public function __construct(
        public PaidAllocationCorrection $correction,
        public bool $wasReplay,
    ) {}
}
