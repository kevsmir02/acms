<?php

namespace App\Actions\Pma;

use App\Models\CogsControlNumberRequestLink;

readonly class LinkCogsControlNumberRequestResult
{
    public function __construct(
        public CogsControlNumberRequestLink $requestLink,
        public bool $wasReplay,
    ) {}
}
