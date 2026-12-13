<?php

namespace App\Support\LegacyStaging;

final readonly class ValidatedElectionArchiveManifest
{
    /**
     * @param  list<ValidatedElectionArchiveEntry>  $elections
     */
    public function __construct(
        public string $manifestPath,
        public string $manifestSha256,
        public string $datasetId,
        public string $sourceLabel,
        public string $sourceVersion,
        public string $sourcePlatformLabel,
        public array $elections,
    ) {}
}
