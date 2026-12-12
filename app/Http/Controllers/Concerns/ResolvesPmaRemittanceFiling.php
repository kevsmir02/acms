<?php

namespace App\Http\Controllers\Concerns;

use App\Models\PmaRemittanceFiling;

trait ResolvesPmaRemittanceFiling
{
    private function findFilingOrFail(string $filing): PmaRemittanceFiling
    {
        $filingId = filter_var($filing, FILTER_VALIDATE_INT);

        if ($filingId === false || $filingId <= 0) {
            abort(404);
        }

        return PmaRemittanceFiling::query()->findOrFail($filingId);
    }
}
