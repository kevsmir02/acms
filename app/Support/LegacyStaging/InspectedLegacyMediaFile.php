<?php

namespace App\Support\LegacyStaging;

final readonly class InspectedLegacyMediaFile
{
    public function __construct(
        public string $status,
        public ?string $reasonCode,
        public string $reasonSummary,
        public ?string $mimeType = null,
        public ?string $canonicalExtension = null,
        public ?int $sizeBytes = null,
        public ?string $actualSha256 = null,
    ) {}

    public function isValid(): bool
    {
        return $this->status === 'valid';
    }

    public function isAbsent(): bool
    {
        return $this->status === 'absent';
    }

    public function isCorrupt(): bool
    {
        return $this->status === 'corrupt';
    }
}
