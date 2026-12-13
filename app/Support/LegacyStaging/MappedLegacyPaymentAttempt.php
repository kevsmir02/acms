<?php

namespace App\Support\LegacyStaging;

use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmitterRole;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

final readonly class MappedLegacyPaymentAttempt
{
    public function __construct(
        public int $attemptNumber,
        public PaymentSubmitterRole $submittedByRole,
        public Money $submittedAmount,
        public ?CarbonImmutable $transferDate,
        public ?CarbonImmutable $submittedAt,
        public bool $submittedDateUnknown,
        public ?string $proofDisk,
        public ?string $proofStorageKey,
        public ?string $proofMimeType,
        public ?int $proofSizeBytes,
        public ?string $proofSha256,
        public bool $proofFileMissing,
        public PaymentReviewDecision $decision,
        public ?CarbonImmutable $decidedAt,
        public ?PaymentDeclineReason $declineReason,
        public ?string $decisionNotes,
    ) {}
}
