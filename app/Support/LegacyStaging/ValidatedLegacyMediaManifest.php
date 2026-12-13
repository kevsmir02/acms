<?php

namespace App\Support\LegacyStaging;

final readonly class ValidatedLegacyMediaManifest
{
    /**
     * @param  list<ValidatedLegacyMediaEntry>  $entries
     */
    public function __construct(
        public string $datasetId,
        public string $sourceLabel,
        public string $sourceVersion,
        public string $manifestPath,
        public string $manifestSha256,
        public bool $isSynthetic,
        public array $entries,
    ) {}
}
