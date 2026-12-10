<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacySourceCollection;

final readonly class DetectedIdentityCandidate
{
    public function __construct(
        public string $dataset,
        public LegacySourceCollection $collection,
        public string $recordRef,
        public string $firstName,
        public ?string $middleName,
        public string $lastName,
        public ?string $pmaNumber,
        public ?string $prcNumber,
        public ?string $recordedClassification,
    ) {}
}
