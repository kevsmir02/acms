<?php

namespace App\Actions\Pma;

use App\Models\ReturnedControlBatch;

readonly class StageReturnedControlBatchResult
{
    public function __construct(
        public ReturnedControlBatch $batch,
        public bool $wasReplay,
    ) {}
}
