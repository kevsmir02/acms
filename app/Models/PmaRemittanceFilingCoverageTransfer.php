<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property Money $transfer_amount
 * @property Money $allocated_to_obligation_amount
 * @property CarbonImmutable|null $transfer_date
 */
class PmaRemittanceFilingCoverageTransfer extends Model
{
    protected $fillable = [
        'pma_remittance_filing_coverage_id',
        'confirmed_payment_transfer_id',
        'payment_submission_id',
        'payment_review_attempt_id',
        'transfer_amount',
        'allocated_to_obligation_amount',
        'transfer_date',
        'proof_sha256',
    ];

    protected $casts = [
        'transfer_amount' => MoneyCast::class,
        'allocated_to_obligation_amount' => MoneyCast::class,
        'transfer_date' => 'immutable_date',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('PMA remittance filing coverage transfer traces are immutable.');
        });

        static::deleting(static function (): never {
            throw new LogicException('PMA remittance filing coverage transfer traces are immutable.');
        });
    }

    /** @return BelongsTo<PmaRemittanceFilingCoverage, $this> */
    public function coverage(): BelongsTo
    {
        return $this->belongsTo(PmaRemittanceFilingCoverage::class, 'pma_remittance_filing_coverage_id');
    }

    /** @return BelongsTo<ConfirmedPaymentTransfer, $this> */
    public function confirmedPaymentTransfer(): BelongsTo
    {
        return $this->belongsTo(ConfirmedPaymentTransfer::class, 'confirmed_payment_transfer_id');
    }

    /** @return BelongsTo<PaymentSubmission, $this> */
    public function paymentSubmission(): BelongsTo
    {
        return $this->belongsTo(PaymentSubmission::class, 'payment_submission_id');
    }

    /** @return BelongsTo<PaymentReviewAttempt, $this> */
    public function paymentReviewAttempt(): BelongsTo
    {
        return $this->belongsTo(PaymentReviewAttempt::class, 'payment_review_attempt_id');
    }
}
