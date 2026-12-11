<?php

namespace App\Support\Pma;

final readonly class ValidatedPmaFilingArtifact
{
    public function __construct(
        public string $sourcePath,
        public string $originalFilename,
        public string $mimeType,
        public string $canonicalExtension,
        public int $sizeBytes,
        public string $sha256,
    ) {}
}
