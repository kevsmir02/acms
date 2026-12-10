<?php

namespace App\Support\LegacyStaging;

final readonly class ValidatedLegacyManifest
{
    /**
     * @param  array<string, list<array<string, mixed>>>  $collections
     */
    public function __construct(
        public string $datasetId,
        public string $sourceLabel,
        public string $sourceSha256,
        public bool $isSynthetic,
        public array $collections,
        public int $totalSourceRecords,
    ) {}
}
