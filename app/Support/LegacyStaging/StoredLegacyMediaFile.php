<?php

namespace App\Support\LegacyStaging;

use Carbon\CarbonImmutable;

final readonly class StoredLegacyMediaFile
{
    public function __construct(
        public string $disk,
        public string $storageKey,
        public string $mimeType,
        public int $sizeBytes,
        public string $sha256,
        public CarbonImmutable $verifiedAtUtc,
    ) {}
}
