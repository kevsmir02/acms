<?php

namespace App\Actions\Certificates;

use App\Models\HistoricalCogsImportRun;

final readonly class HistoricalCogsImportResult
{
    public function __construct(
        public HistoricalCogsImportRun $run,
        public bool $isInterrupted,
        public int $processedInThisInvocation,
    ) {}
}
