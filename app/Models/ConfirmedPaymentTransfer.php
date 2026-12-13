<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property Money $transfer_amount
 * @property CarbonImmutable|null $transfer_date
 */
class ConfirmedPaymentTransfer extends Model
{
    protected $fillable = [
        'confirmed_payment_id',
        'payment_submission_id',
        'payment_review_attempt_id',
        'transfer_amount',
        'transfer_date',
        'proof_sha256',
    ];

    protected $casts = [
        'transfer_amount' => MoneyCast::class,
        'transfer_date' => 'immutable_date',
    ];

    /** @return BelongsTo<ConfirmedPayment, $this> */
    public function confirmedPayment(): BelongsTo
    {
        return $this->belongsTo(ConfirmedPayment::class, 'confirmed_payment_id');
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

    /** @return HasMany<ConfirmedPaymentTransferAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(ConfirmedPaymentTransferAllocation::class, 'confirmed_payment_transfer_id')
            ->orderBy('obligation_id');
    }
}
