<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\LegacyMediaCategory;
use App\Enums\LegacyMediaDisposition;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmitterRole;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Database\Factories\PaymentReviewAttemptFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property Money $submitted_amount
 * @property CarbonImmutable|null $transfer_date
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $decided_at
 * @property list<array{
 *     obligationId: string,
 *     title: string,
 *     obligationKind: string,
 *     fiscalYearLabel: string|null,
 *     coveredPeriodLabel: string|null,
 *     amountOwed: string,
 * }> $claimed_obligations_snapshot
 */
class PaymentReviewAttempt extends Model
{
    /** @use HasFactory<PaymentReviewAttemptFactory> */
    use HasFactory;

    protected $fillable = [
        'payment_submission_id',
        'attempt_number',
        'previous_attempt_id',
        'is_current',
        'submitted_by_user_id',
        'submitted_by_role',
        'submitted_amount',
        'transfer_date',
        'claimed_obligations_snapshot',
        'submitted_at',
        'submitted_date_unknown',
        'proof_disk',
        'proof_storage_key',
        'proof_mime_type',
        'proof_size_bytes',
        'proof_sha256',
        'proof_file_missing',
        'decision',
        'decided_by_user_id',
        'decided_at',
        'decline_reason',
        'decision_notes',
    ];

    protected $casts = [
        'attempt_number' => 'integer',
        'is_current' => 'boolean',
        'submitted_by_role' => PaymentSubmitterRole::class,
        'submitted_amount' => MoneyCast::class,
        'transfer_date' => 'immutable_date',
        'claimed_obligations_snapshot' => 'array',
        'submitted_at' => 'immutable_datetime',
        'submitted_date_unknown' => 'boolean',
        'proof_size_bytes' => 'integer',
        'proof_file_missing' => 'boolean',
        'decision' => PaymentReviewDecision::class,
        'decided_at' => 'immutable_datetime',
        'decline_reason' => PaymentDeclineReason::class,
    ];

    /** @return BelongsTo<PaymentSubmission, $this> */
    public function paymentSubmission(): BelongsTo
    {
        return $this->belongsTo(PaymentSubmission::class, 'payment_submission_id');
    }

    /** @return BelongsTo<self, $this> */
    public function previousAttempt(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_attempt_id');
    }

    /** @return BelongsTo<User, $this> */
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }

    /** @return HasOne<ConfirmedPayment, $this> */
    public function confirmedPayment(): HasOne
    {
        return $this->hasOne(ConfirmedPayment::class, 'payment_review_attempt_id');
    }

    /** @return HasOne<ConfirmedPaymentTransfer, $this> */
    public function confirmedPaymentTransfer(): HasOne
    {
        return $this->hasOne(ConfirmedPaymentTransfer::class, 'payment_review_attempt_id');
    }

    /** @return HasMany<LegacyMediaArtifact, $this> */
    public function recoveredLegacyMediaArtifacts(): HasMany
    {
        return $this->hasMany(LegacyMediaArtifact::class, 'linked_payment_review_attempt_id')
            ->where('disposition', LegacyMediaDisposition::Recovered->value)
            ->where('media_category', LegacyMediaCategory::Proof->value)
            ->where('is_restricted', false)
            ->whereNotNull('storage_disk')
            ->whereNotNull('storage_key')
            ->orderByDesc('content_version')
            ->orderByDesc('id');
    }
}
