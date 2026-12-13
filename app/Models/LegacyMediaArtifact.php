<?php

namespace App\Models;

use App\Enums\LegacyMediaCategory;
use App\Enums\LegacyMediaDisposition;
use Carbon\CarbonImmutable;
use Database\Factories\LegacyMediaArtifactFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property LegacyMediaCategory $media_category
 * @property LegacyMediaDisposition $disposition
 * @property int $content_version
 * @property bool $is_restricted
 * @property bool $is_historical_read_only
 * @property int|null $size_bytes
 * @property array<string, mixed> $provenance_metadata
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class LegacyMediaArtifact extends Model
{
    /** @use HasFactory<LegacyMediaArtifactFactory> */
    use HasFactory;

    protected $fillable = [
        'batch_id',
        'last_conversion_run_id',
        'legacy_source_dataset',
        'manifest_entry_key',
        'media_category',
        'source_collection',
        'source_record_ref',
        'source_relative_path',
        'original_basename',
        'normalized_basename',
        'content_version',
        'source_version',
        'claimed_owner_legacy_ref',
        'owner_member_id',
        'owner_identity_candidate_id',
        'linked_payment_submission_id',
        'linked_payment_review_attempt_id',
        'linked_election_candidate_id',
        'disposition',
        'is_restricted',
        'is_historical_read_only',
        'expected_sha256',
        'actual_sha256',
        'storage_disk',
        'storage_key',
        'detected_mime_type',
        'size_bytes',
        'disposition_reason_code',
        'disposition_summary',
        'provenance_metadata',
        'verified_at',
    ];

    protected $casts = [
        'media_category' => LegacyMediaCategory::class,
        'disposition' => LegacyMediaDisposition::class,
        'content_version' => 'integer',
        'is_restricted' => 'boolean',
        'is_historical_read_only' => 'boolean',
        'size_bytes' => 'integer',
        'verified_at' => 'immutable_datetime',
    ];

    /**
     * @return Attribute<array<string, mixed>, array<string, mixed>>
     */
    protected function provenanceMetadata(): Attribute
    {
        return Attribute::make(
            get: static function (mixed $value): array {
                if (! is_string($value) || $value === '') {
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

    /** @return BelongsTo<LegacyImportBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(LegacyImportBatch::class, 'batch_id');
    }

    /** @return BelongsTo<LegacyConversionRun, $this> */
    public function lastConversionRun(): BelongsTo
    {
        return $this->belongsTo(LegacyConversionRun::class, 'last_conversion_run_id');
    }

    /** @return BelongsTo<Member, $this> */
    public function ownerMember(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'owner_member_id');
    }

    /** @return BelongsTo<LegacyIdentityCandidate, $this> */
    public function ownerIdentityCandidate(): BelongsTo
    {
        return $this->belongsTo(LegacyIdentityCandidate::class, 'owner_identity_candidate_id');
    }

    /** @return BelongsTo<PaymentSubmission, $this> */
    public function linkedPaymentSubmission(): BelongsTo
    {
        return $this->belongsTo(PaymentSubmission::class, 'linked_payment_submission_id');
    }

    /** @return BelongsTo<PaymentReviewAttempt, $this> */
    public function linkedPaymentReviewAttempt(): BelongsTo
    {
        return $this->belongsTo(PaymentReviewAttempt::class, 'linked_payment_review_attempt_id');
    }

    /** @return BelongsTo<ElectionCandidate, $this> */
    public function linkedElectionCandidate(): BelongsTo
    {
        return $this->belongsTo(ElectionCandidate::class, 'linked_election_candidate_id');
    }

    /** @return HasMany<LegacyMediaRecoveryItem, $this> */
    public function recoveryItems(): HasMany
    {
        return $this->hasMany(LegacyMediaRecoveryItem::class, 'media_artifact_id')
            ->orderByDesc('processed_at')
            ->orderByDesc('id');
    }

    public function isHistoricalGif(): bool
    {
        return $this->detected_mime_type === 'image/gif';
    }
}
