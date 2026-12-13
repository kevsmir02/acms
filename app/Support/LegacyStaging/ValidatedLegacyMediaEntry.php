<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacyMediaCategory;

final readonly class ValidatedLegacyMediaEntry
{
    public function __construct(
        public string $entryKey,
        public LegacyMediaCategory $category,
        public ?string $sourceCollection,
        public ?string $sourceRecordRef,
        public string $sourceRelativePath,
        public string $resolvedAbsolutePath,
        public string $originalBasename,
        public string $normalizedBasename,
        public ?string $claimedOwnerLegacyRef,
        public ?string $candidateCode,
        public ?string $expectedSha256,
    ) {}
}
