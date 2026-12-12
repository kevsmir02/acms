<?php

namespace App\Models;

use App\Enums\CogsCertificateReleaseStatus;
use App\Enums\CogsSpecimenMode;
use Carbon\CarbonImmutable;
use Database\Factories\CogsCertificateFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * @property CogsSpecimenMode $specimen_mode
 * @property CarbonImmutable $control_encoded_at
 * @property CarbonImmutable $certificate_date
 * @property CarbonImmutable $expires_on
 * @property CarbonImmutable $issued_at
 * @property CarbonImmutable $artifact_verified_at
 * @property array<string, mixed> $rendered_inputs_snapshot
 * @property array<string, mixed> $eligibility_basis_snapshot
 */
class CogsCertificate extends Model
{
    /** @use HasFactory<CogsCertificateFactory> */
    use HasFactory;

    protected $fillable = [
        'member_id',
        'fiscal_year_id',
        'returned_control_number_id',
        'control_number_literal',
        'control_number_normalized',
        'prc_licence_verification_id',
        'specimen_mode',
        'control_encoded_at',
        'certificate_date',
        'expires_on',
        'issued_at',
        'issued_by_user_id',
        'artifact_disk',
        'artifact_storage_key',
        'artifact_filename',
        'artifact_mime_type',
        'artifact_size_bytes',
        'artifact_sha256',
        'artifact_verified_at',
        'rendered_inputs_snapshot',
        'eligibility_basis_snapshot',
        'idempotency_key',
        'request_fingerprint',
    ];

    protected $casts = [
        'specimen_mode' => CogsSpecimenMode::class,
        'control_encoded_at' => 'immutable_datetime',
        'certificate_date' => 'immutable_date',
        'expires_on' => 'immutable_date',
        'issued_at' => 'immutable_datetime',
        'artifact_size_bytes' => 'integer',
        'artifact_verified_at' => 'immutable_datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Issued COGS certificate records are immutable and cannot be updated.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Issued COGS certificate records are immutable and cannot be deleted.');
        });
    }

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    protected function renderedInputsSnapshot(): Attribute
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

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    protected function eligibilityBasisSnapshot(): Attribute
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

    public function isReleased(): bool
    {
        $release = $this->relationLoaded('release')
            ? $this->release
            : $this->release()->first();

        if (! $release instanceof CogsCertificateRelease) {
            return false;
        }

        return match ($release->release_status) {
            CogsCertificateReleaseStatus::Released => true,
        };
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    /** @return BelongsTo<FiscalYear, $this> */
    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class, 'fiscal_year_id');
    }

    /** @return BelongsTo<ReturnedControlNumber, $this> */
    public function returnedControlNumber(): BelongsTo
    {
        return $this->belongsTo(ReturnedControlNumber::class, 'returned_control_number_id');
    }

    /** @return BelongsTo<PrcLicenceVerification, $this> */
    public function prcLicenceVerification(): BelongsTo
    {
        return $this->belongsTo(PrcLicenceVerification::class, 'prc_licence_verification_id');
    }

    /** @return BelongsTo<User, $this> */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }

    /** @return HasOne<CogsCertificateRelease, $this> */
    public function release(): HasOne
    {
        return $this->hasOne(CogsCertificateRelease::class, 'cogs_certificate_id');
    }
}
