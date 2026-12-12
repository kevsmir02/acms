<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacySourceCollection;
use App\Enums\PaymentSubmitterRole;
use App\Models\LegacyStagedRecord;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

final readonly class MappedLegacyPayment
{
    /**
     * @param  list<LegacyStagedRecord>  $groupRecords
     * @param  list<array{collection: LegacySourceCollection, recordRef: string, expectedAllocatedAmount: Money|null}>  $targetObligationRefs
     * @param  list<MappedLegacyPaymentAttempt>  $attempts
     * @param  list<MappedLegacyPaymentTransfer>  $evidencedTransfers
     */
    public function __construct(
        public string $kind,
        public LegacyStagedRecord $primaryRecord,
        public array $groupRecords,
        public array $targetObligationRefs,
        public PaymentSubmitterRole $submittedByRole,
        public Money $totalPaymentAmount,
        public ?CarbonImmutable $transferDate,
        public ?CarbonImmutable $approvedAt,
        public bool $approvalDateUnknown,
        public array $attempts,
        public array $evidencedTransfers,
        public ?string $parentDefinitionCollection,
        public ?string $parentDefinitionRef,
        public ?string $parentInputHash,
        public ?string $groupInputHash,
        public ?string $transferGroupRef,
        public bool $isMultiObligationTransfer,
    ) {}
}
