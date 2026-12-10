<?php

namespace App\Actions\Finance;

use App\Models\BalanceDefinition;
use Illuminate\Support\Facades\DB;

class DeactivateBalanceDefinition
{
    public function execute(BalanceDefinition $balanceDefinition): bool
    {
        return DB::transaction(static function () use ($balanceDefinition): bool {
            $locked = BalanceDefinition::query()
                ->whereKey($balanceDefinition->id)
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
