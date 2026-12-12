<?php

namespace App\Actions\Pma;

use App\Models\ReturnedControlNumber;

readonly class RecordReturnedControlNumberResult
{
    public function __construct(
        public ReturnedControlNumber $returnedControl,
        public bool $wasReplay,
    ) {}
}
