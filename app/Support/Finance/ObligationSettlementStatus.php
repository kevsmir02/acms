<?php

namespace App\Support\Finance;

final readonly class ObligationSettlementStatus
{
    public function __construct(
        public bool $hasConfirmedPayments = false,
        public bool $hasPaymentAllocations = false,
        public bool $hasActiveAwaitingReviewSubmissions = false,
    ) {}

    public static function clear(): self
    {
        return new self;
    }

    public function hasConfirmedSettlement(): bool
    {
        return $this->hasConfirmedPayments || $this->hasPaymentAllocations;
    }

    public function blocksMutation(): bool
    {
        return $this->hasConfirmedPayments
            || $this->hasPaymentAllocations
            || $this->hasActiveAwaitingReviewSubmissions;
    }

    public function blockingReason(): ?string
    {
        if ($this->hasConfirmedPayments) {
            return 'This obligation already has a confirmed payment and cannot be revised or voided.';
        }

        if ($this->hasPaymentAllocations) {
            return 'This obligation already has a payment allocation and cannot be revised or voided.';
        }

        if ($this->hasActiveAwaitingReviewSubmissions) {
            return 'This obligation has an active payment submission awaiting review and cannot be revised or voided.';
        }

        return null;
    }
}
