<?php

namespace App\Support\Pma;

use App\Contracts\Pma\ReturnedControlBatchApplyHook;
use App\Models\ReturnedControlBatchApplyItem;
use App\Models\ReturnedControlBatchApplyRun;
use App\Models\ReturnedControlBatchRow;

class NullReturnedControlBatchApplyHook implements ReturnedControlBatchApplyHook
{
    public function beforeRow(
        ReturnedControlBatchApplyRun $run,
        ReturnedControlBatchRow $row,
        int $index,
    ): void {}

    public function afterRow(
        ReturnedControlBatchApplyRun $run,
        ReturnedControlBatchRow $row,
        ReturnedControlBatchApplyItem $item,
        int $index,
    ): void {}
}
