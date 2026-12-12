<?php

namespace App\Models;

use App\Enums\PrcLicenceVerificationStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PrcLicenceVerificationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property PrcLicenceVerificationStatus $verification_status
 * @property CarbonImmutable|null $verified_expiry_date
 * @property CarbonImmutable $verified_at
 */
class PrcLicenceVerification extends Model
{
    /** @use HasFactory<PrcLicenceVerificationFactory> */
    use HasFactory;

    protected $fillable = [
        'member_id',
        'verification_status',
        'verified_prc_number',
        'verified_expiry_date',
        'evidence_source',
        'external_evidence_reference',
        'verification_notes',
        'verified_by_user_id',
        'verified_at',
        'idempotency_key',
    ];

    protected $casts = [
        'verification_status' => PrcLicenceVerificationStatus::class,
        'verified_expiry_date' => 'immutable_date',
        'verified_at' => 'immutable_datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('PRC licence verification records are immutable and cannot be updated.');
        });

        static::deleting(static function (): never {
            throw new LogicException('PRC licence verification records are immutable and cannot be deleted.');
        });
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    /** @return BelongsTo<User, $this> */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }
}
