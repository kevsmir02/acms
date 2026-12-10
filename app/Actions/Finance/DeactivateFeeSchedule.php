<?php

namespace App\Actions\Finance;

use App\Models\FeeSchedule;
use Illuminate\Support\Facades\DB;

class DeactivateFeeSchedule
{
    public function execute(FeeSchedule $feeSchedule): bool
    {
        return DB::transaction(static function () use ($feeSchedule): bool {
            $locked = FeeSchedule::query()
                ->whereKey($feeSchedule->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->is_active) {
                return false;
            }

            $locked->is_active = false;
            $locked->deactivated_at = now()->utc();
            $locked->save();

            return true;
        });
    }
}
