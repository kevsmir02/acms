<?php

namespace App\Support\Certificates;

final readonly class ValidatedHistoricalCogsManifest
{
    /**
     * @param  list<ValidatedHistoricalCogsRecord>  $records
     */
    public function __construct(
        public string $datasetId,
        public string $sourceLabel,
        public string $manifestSha256,
        public bool $isSynthetic,
        public array $records,
    ) {}
}
