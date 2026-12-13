<?php

namespace App\Support\Certificates;

use Carbon\CarbonImmutable;

final readonly class StoredHistoricalCogsArtifact
{
    public function __construct(
        public string $disk,
        public string $storageKey,
        public string $originalFilename,
        public string $mimeType,
        public int $sizeBytes,
        public string $sha256,
        public CarbonImmutable $verifiedAtUtc,
    ) {}
}
