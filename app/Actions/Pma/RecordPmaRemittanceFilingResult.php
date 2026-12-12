<?php

namespace App\Actions\Pma;

use App\Models\PmaRemittanceFiling;

final readonly class RecordPmaRemittanceFilingResult
{
    public function __construct(
        public PmaRemittanceFiling $filing,
        public bool $wasReplay,
    ) {}
}
