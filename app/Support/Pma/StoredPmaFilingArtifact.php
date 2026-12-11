<?php

namespace App\Support\Pma;

final readonly class StoredPmaFilingArtifact
{
    public function __construct(
        public string $disk,
        public string $storageKey,
        public string $originalFilename,
        public string $mimeType,
        public int $sizeBytes,
        public string $sha256,
    ) {}
}
