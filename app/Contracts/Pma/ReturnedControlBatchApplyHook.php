<?php

namespace App\Contracts\Pma;

use App\Models\ReturnedControlBatchApplyItem;
use App\Models\ReturnedControlBatchApplyRun;
use App\Models\ReturnedControlBatchRow;

interface ReturnedControlBatchApplyHook
{
    public function beforeRow(
        ReturnedControlBatchApplyRun $run,
        ReturnedControlBatchRow $row,
        int $index,
    ): void;

    public function afterRow(
        ReturnedControlBatchApplyRun $run,
        ReturnedControlBatchRow $row,
        ReturnedControlBatchApplyItem $item,
        int $index,
    ): void;
}
