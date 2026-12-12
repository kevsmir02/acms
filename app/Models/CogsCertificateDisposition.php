<?php

namespace App\Models;

use App\Enums\CogsCertificateDispositionReasonCategory;
use App\Enums\CogsCertificateDispositionType;
use Carbon\CarbonImmutable;
use Database\Factories\CogsCertificateDispositionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property CogsCertificateDispositionType $disposition_type
 * @property CogsCertificateDispositionReasonCategory $reason_category
 * @property CarbonImmutable $recorded_at
 */
class CogsCertificateDisposition extends Model
{
    /** @use HasFactory<CogsCertificateDispositionFactory> */
    use HasFactory;

    protected $fillable = [
        'cogs_certificate_id',
        'disposition_type',
        'replacement_certificate_id',
        'reason_category',
        'disposition_reason',
        'authority_reference',
        'evidence_summary',
        'recorded_by_user_id',
        'recorded_at',
        'original_artifact_sha256',
        'idempotency_key',
        'request_fingerprint',
    ];

    protected $casts = [
        'disposition_type' => CogsCertificateDispositionType::class,
        'reason_category' => CogsCertificateDispositionReasonCategory::class,
        'recorded_at' => 'immutable_datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('COGS certificate disposition records are immutable and cannot be updated.');
        });

        static::deleting(static function (): never {
            throw new LogicException('COGS certificate disposition records are immutable and cannot be deleted.');
        });
    }

    /** @return BelongsTo<CogsCertificate, $this> */
    public function certificate(): BelongsTo
    {
        return $this->belongsTo(CogsCertificate::class, 'cogs_certificate_id');
    }

    /** @return BelongsTo<CogsCertificate, $this> */
    public function replacementCertificate(): BelongsTo
    {
        return $this->belongsTo(CogsCertificate::class, 'replacement_certificate_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }
}
