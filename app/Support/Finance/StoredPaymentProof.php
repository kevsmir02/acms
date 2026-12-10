<?php

namespace App\Support\Finance;

final readonly class StoredPaymentProof
{
    public function __construct(
        public string $disk,
        public string $storageKey,
        public string $mimeType,
        public int $sizeBytes,
        public string $sha256,
    ) {}
}
