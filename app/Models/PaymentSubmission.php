<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\PaymentSubmitterRole;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Database\Factories\PaymentSubmissionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property Money $submitted_amount
 * @property CarbonImmutable|null $transfer_date
 */
class PaymentSubmission extends Model
{
    /** @use HasFactory<PaymentSubmissionFactory> */
    use HasFactory;

    protected $fillable = [
        'member_id',
        'created_by_user_id',
        'submitted_by_role',
        'submitted_amount',
        'transfer_date',
        'status',
        'legacy_source_dataset',
        'legacy_source_collection',
        'legacy_source_record_ref',
    ];

    protected $casts = [
        'submitted_by_role' => PaymentSubmitterRole::class,
        'submitted_amount' => MoneyCast::class,
        'transfer_date' => 'immutable_date',
        'status' => PaymentSubmissionStatus::class,
    ];

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return HasMany<PaymentSubmissionObligation, $this> */
    public function obligationLinks(): HasMany
    {
        return $this->hasMany(PaymentSubmissionObligation::class, 'payment_submission_id');
    }

    /** @return BelongsToMany<Obligation, $this> */
    public function obligations(): BelongsToMany
    {
        return $this->belongsToMany(
            Obligation::class,
            'payment_submission_obligations',
            'payment_submission_id',
            'obligation_id',
        )->withTimestamps();
    }

    /** @return HasMany<PaymentReviewAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(PaymentReviewAttempt::class, 'payment_submission_id')
            ->orderBy('attempt_number');
    }

    /** @return HasOne<PaymentReviewAttempt, $this> */
    public function currentAttempt(): HasOne
    {
        return $this->hasOne(PaymentReviewAttempt::class, 'payment_submission_id')
            ->where('is_current', true);
    }

    /** @return HasOne<ConfirmedPayment, $this> */
    public function confirmedPayment(): HasOne
    {
        return $this->hasOne(ConfirmedPayment::class, 'payment_submission_id');
    }

    /** @return HasOne<ConfirmedPaymentTransfer, $this> */
    public function confirmedPaymentTransfer(): HasOne
    {
        return $this->hasOne(ConfirmedPaymentTransfer::class, 'payment_submission_id');
    }

    public function resolveConfirmedPayment(): ?ConfirmedPayment
    {
        if ($this->confirmedPayment instanceof ConfirmedPayment) {
            return $this->confirmedPayment;
        }

        $transfer = $this->confirmedPaymentTransfer;

        if ($transfer instanceof ConfirmedPaymentTransfer && $transfer->confirmedPayment instanceof ConfirmedPayment) {
            return $transfer->confirmedPayment;
        }

        return null;
    }

    public function hasReallocatedConfirmedPayment(): bool
    {
        $confirmedPayment = $this->resolveConfirmedPayment();

        if (! $confirmedPayment instanceof ConfirmedPayment) {
            return false;
        }

        if ($confirmedPayment->relationLoaded('allocationCorrections')) {
            return $confirmedPayment->allocationCorrections->isNotEmpty();
        }

        return $confirmedPayment->allocationCorrections()->exists();
    }
}
