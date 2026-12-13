<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Database\Factories\ConfirmedPaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property Money $confirmed_amount
 * @property CarbonImmutable|null $approved_at
 */
class ConfirmedPayment extends Model
{
    /** @use HasFactory<ConfirmedPaymentFactory> */
    use HasFactory;

    protected $fillable = [
        'payment_submission_id',
        'payment_review_attempt_id',
        'member_id',
        'confirmed_amount',
        'approved_by_user_id',
        'approved_at',
        'approval_date_unknown',
        'allocation_version',
        'legacy_source_dataset',
        'legacy_source_collection',
        'legacy_source_record_ref',
    ];

    protected $casts = [
        'confirmed_amount' => MoneyCast::class,
        'approved_at' => 'immutable_datetime',
        'approval_date_unknown' => 'boolean',
        'allocation_version' => 'integer',
    ];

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

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    /** @return HasMany<PaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'confirmed_payment_id')
            ->orderBy('obligation_id');
    }

    /** @return HasMany<ConfirmedPaymentTransfer, $this> */
    public function transfers(): HasMany
    {
        return $this->hasMany(ConfirmedPaymentTransfer::class, 'confirmed_payment_id')
            ->orderBy('transfer_date')
            ->orderBy('payment_submission_id');
    }

    /** @return HasMany<PaidAllocationCorrection, $this> */
    public function allocationCorrections(): HasMany
    {
        return $this->hasMany(PaidAllocationCorrection::class, 'confirmed_payment_id')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');
    }

    /** @return HasMany<PmaRemittanceFilingCoverage, $this> */
    public function pmaRemittanceCoverages(): HasMany
    {
        return $this->hasMany(PmaRemittanceFilingCoverage::class, 'confirmed_payment_id')
            ->orderBy('recorded_at')
            ->orderBy('id');
    }
}
