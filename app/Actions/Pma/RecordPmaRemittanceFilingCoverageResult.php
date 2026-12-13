<?php

namespace App\Actions\Pma;

use App\Models\PmaRemittanceFilingCoverage;

final readonly class RecordPmaRemittanceFilingCoverageResult
{
    public function __construct(
        public PmaRemittanceFilingCoverage $coverage,
        public bool $wasReplay,
    ) {}
}
