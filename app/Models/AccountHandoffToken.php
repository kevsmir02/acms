<?php

namespace App\Models;

use App\Enums\AccountVerificationPermittedUse;
use App\Enums\AccountVerificationPurpose;
use Carbon\CarbonImmutable;
use Database\Factories\AccountHandoffTokenFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property AccountVerificationPurpose $purpose
 * @property AccountVerificationPermittedUse $permitted_use
 * @property CarbonImmutable $issued_at
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $redeemed_at
 * @property CarbonImmutable|null $revoked_at
 */
class AccountHandoffToken extends Model
{
    /** @use HasFactory<AccountHandoffTokenFactory> */
    use HasFactory;

    protected $fillable = [
        'verification_decision_id',
        'member_id',
        'purpose',
        'permitted_use',
        'target_email',
        'token_hash',
        'issued_at',
        'expires_at',
        'redeemed_at',
        'revoked_at',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected $casts = [
        'purpose' => AccountVerificationPurpose::class,
        'permitted_use' => AccountVerificationPermittedUse::class,
        'issued_at' => 'immutable_datetime',
        'expires_at' => 'immutable_datetime',
        'redeemed_at' => 'immutable_datetime',
        'revoked_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<AccountVerificationDecision, $this> */
    public function verificationDecision(): BelongsTo
    {
        return $this->belongsTo(AccountVerificationDecision::class, 'verification_decision_id');
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    public static function hashRawToken(string $rawToken): string
    {
        return hash('sha256', trim($rawToken));
    }

    public function isExpired(?CarbonImmutable $at = null): bool
    {
        $now = $at ?? CarbonImmutable::now('UTC');

        return $this->expires_at->lessThanOrEqualTo($now);
    }

    public function isUsable(?CarbonImmutable $at = null): bool
    {
        return $this->redeemed_at === null
            && $this->revoked_at === null
            && ! $this->isExpired($at);
    }
}
