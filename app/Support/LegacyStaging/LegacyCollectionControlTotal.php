<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacySourceCollection;

final readonly class LegacyCollectionControlTotal
{
    public function __construct(
        public LegacySourceCollection $collection,
        public ?string $recordedStatus,
        public int $recordCount,
        public ?string $totalAmount,
    ) {}
}
