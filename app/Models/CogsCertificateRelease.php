<?php

namespace App\Models;

use App\Enums\CogsCertificateReleaseStatus;
use Carbon\CarbonImmutable;
use Database\Factories\CogsCertificateReleaseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property CogsCertificateReleaseStatus $release_status
 * @property CarbonImmutable $released_at
 * @property CarbonImmutable $release_date_local
 * @property bool $released_with_issuance
 * @property array<string, mixed> $release_eligibility_snapshot
 */
class CogsCertificateRelease extends Model
{
    /** @use HasFactory<CogsCertificateReleaseFactory> */
    use HasFactory;

    protected $fillable = [
        'cogs_certificate_id',
        'release_status',
        'released_by_user_id',
        'released_at',
        'release_date_local',
        'released_with_issuance',
        'release_reason',
        'release_authority_reference',
        'prc_licence_verification_id',
        'release_eligibility_snapshot',
        'idempotency_key',
    ];

    protected $casts = [
        'release_status' => CogsCertificateReleaseStatus::class,
        'released_at' => 'immutable_datetime',
        'release_date_local' => 'immutable_date',
        'released_with_issuance' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('COGS certificate release authorization records are immutable and cannot be updated.');
        });

        static::deleting(static function (): never {
            throw new LogicException('COGS certificate release authorization records are immutable and cannot be deleted.');
        });
    }

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    protected function releaseEligibilitySnapshot(): Attribute
    {
        return Attribute::make(
            get: static function (mixed $value): array {
                if (is_array($value)) {
                    return $value;
                }

                if (! is_string($value) || trim($value) === '') {
                    return [];
                }

                $decoded = json_decode($value, true);

                return is_array($decoded) ? $decoded : [];
            },
            set: static function (mixed $value): string {
                if (! is_array($value) || $value === []) {
                    return '{}';
                }

                return json_encode($value, JSON_THROW_ON_ERROR);
            },
        );
    }

    /** @return BelongsTo<CogsCertificate, $this> */
    public function certificate(): BelongsTo
    {
        return $this->belongsTo(CogsCertificate::class, 'cogs_certificate_id');
    }

    /** @return BelongsTo<User, $this> */
    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by_user_id');
    }

    /** @return BelongsTo<PrcLicenceVerification, $this> */
    public function prcLicenceVerification(): BelongsTo
    {
        return $this->belongsTo(PrcLicenceVerification::class, 'prc_licence_verification_id');
    }
}
