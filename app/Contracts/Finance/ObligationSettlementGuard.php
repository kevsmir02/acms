<?php

namespace App\Contracts\Finance;

use App\Models\Obligation;
use App\Support\Finance\ObligationSettlementStatus;

interface ObligationSettlementGuard
{
    public function inspect(Obligation $obligation): ObligationSettlementStatus;
}
