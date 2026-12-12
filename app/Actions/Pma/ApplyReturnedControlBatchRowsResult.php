<?php

namespace App\Actions\Pma;

use App\Models\ReturnedControlBatchApplyRun;

class ApplyReturnedControlBatchRowsResult
{
    public function __construct(
        public readonly ReturnedControlBatchApplyRun $run,
        public readonly bool $wasReplay,
    ) {}
}
