<?php

namespace App\Models;

use App\Enums\AccountContactChannelOwnership;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationPermittedUse;
use App\Enums\AccountVerificationPurpose;
use Carbon\CarbonImmutable;
use Database\Factories\AccountVerificationDecisionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property AccountVerificationPurpose $purpose
 * @property AccountVerificationPermittedUse $permitted_use
 * @property AccountContactChannelOwnership $channel_ownership
 * @property AccountVerificationDecisionStatus $status
 * @property CarbonImmutable $decided_at
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $consumed_at
 * @property CarbonImmutable|null $revoked_at
 */
class AccountVerificationDecision extends Model
{
    /** @use HasFactory<AccountVerificationDecisionFactory> */
    use HasFactory;

    protected $fillable = [
        'member_id',
        'actor_user_id',
        'purpose',
        'permitted_use',
        'target_email',
        'channel_ownership',
        'status',
        'evidence_reference',
        'is_synthetic',
        'max_uses',
        'uses_count',
        'decided_at',
        'expires_at',
        'consumed_at',
        'consumed_by_user_id',
        'revoked_at',
        'revoked_by_user_id',
        'revocation_reason',
    ];

    protected $casts = [
        'purpose' => AccountVerificationPurpose::class,
        'permitted_use' => AccountVerificationPermittedUse::class,
        'channel_ownership' => AccountContactChannelOwnership::class,
        'status' => AccountVerificationDecisionStatus::class,
        'is_synthetic' => 'boolean',
        'max_uses' => 'integer',
        'uses_count' => 'integer',
        'decided_at' => 'immutable_datetime',
        'expires_at' => 'immutable_datetime',
        'consumed_at' => 'immutable_datetime',
        'revoked_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function consumedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'consumed_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_user_id');
    }

    /** @return HasOne<AccountHandoffToken, $this> */
    public function handoffToken(): HasOne
    {
        return $this->hasOne(AccountHandoffToken::class, 'verification_decision_id');
    }

    public function isExpired(?CarbonImmutable $at = null): bool
    {
        $now = $at ?? CarbonImmutable::now('UTC');

        return $this->expires_at->lessThanOrEqualTo($now);
    }

    public function isActiveForPurpose(AccountVerificationPurpose $purpose, ?CarbonImmutable $at = null): bool
    {
        return $this->status === AccountVerificationDecisionStatus::Approved
            && $this->purpose === $purpose
            && $this->permitted_use->allowsPurpose($purpose)
            && $this->channel_ownership === AccountContactChannelOwnership::VerifiedMemberOwned
            && $this->uses_count < $this->max_uses
            && $this->consumed_at === null
            && $this->revoked_at === null
            && ! $this->isExpired($at);
    }
}
