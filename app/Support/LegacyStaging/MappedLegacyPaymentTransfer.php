<?php

namespace App\Support\LegacyStaging;

use App\Enums\PaymentSubmitterRole;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

final readonly class MappedLegacyPaymentTransfer
{
    public function __construct(
        public Money $transferAmount,
        public ?CarbonImmutable $transferDate,
        public ?CarbonImmutable $submittedAt,
        public bool $submittedDateUnknown,
        public PaymentSubmitterRole $submittedByRole,
        public ?string $proofDisk,
        public ?string $proofStorageKey,
        public ?string $proofMimeType,
        public ?int $proofSizeBytes,
        public ?string $proofSha256,
        public bool $proofFileMissing,
        public ?string $decisionNotes,
    ) {}
}
