<?php

namespace App\Support\Finance;

final readonly class ValidatedPaymentProof
{
    public function __construct(
        public string $sourcePath,
        public string $mimeType,
        public string $canonicalExtension,
        public int $sizeBytes,
        public string $sha256,
    ) {}
}
