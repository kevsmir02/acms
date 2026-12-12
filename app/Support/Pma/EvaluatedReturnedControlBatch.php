<?php

namespace App\Support\Pma;

readonly class EvaluatedReturnedControlBatch
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $tabSummaries
     * @param  list<array<string, mixed>>  $periodSummaries
     */
    public function __construct(
        public int $tabCount,
        public int $totalRowCount,
        public int $readyForReviewCount,
        public int $heldCount,
        public int $unsupportedCount,
        public int $multiReportRowCount,
        public int $repeatedControlRowCount,
        public array $tabSummaries,
        public array $periodSummaries,
        public array $rows,
    ) {}
}
