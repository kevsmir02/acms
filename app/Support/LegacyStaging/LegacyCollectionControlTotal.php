<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacySourceCollection;
use App\Support\Money\Money;

final readonly class LegacyCollectionControlTotal
{
    public function __construct(
        public LegacySourceCollection $collection,
        public ?string $recordedStatus,
        public int $recordCount,
        public ?Money $totalAmount,
    ) {}
}
