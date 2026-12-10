<?php

namespace App\Actions\Finance;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Models\Obligation;
use App\Support\Finance\ObligationSettlementStatus;

class NullObligationSettlementGuard implements ObligationSettlementGuard
{
    public function inspect(Obligation $obligation): ObligationSettlementStatus
    {
        return ObligationSettlementStatus::clear();
    }
}
