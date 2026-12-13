<?php

namespace App\Models;

use App\Enums\HistoricalCogsConflictReason;
use App\Enums\HistoricalCogsEvidenceClassification;
use Carbon\CarbonImmutable;
use Database\Factories\HistoricalCogsRecordFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property HistoricalCogsEvidenceClassification $evidence_classification
 * @property HistoricalCogsConflictReason|null $conflict_reason
 * @property bool $is_synthetic
 * @property bool $is_held
 * @property array<string, mixed> $conflict_details
 * @property CarbonImmutable|null $return_date
 * @property bool $return_date_unknown
 * @property CarbonImmutable|null $issued_date
 * @property bool $issued_date_unknown
 * @property CarbonImmutable|null $sent_at
 * @property bool $send_date_unknown
 * @property int|null $artifact_size_bytes
 * @property CarbonImmutable|null $artifact_verified_at
 * @property array<string, mixed> $source_metadata
 */
class HistoricalCogsRecord extends Model
{
    /** @use HasFactory<HistoricalCogsRecordFactory> */
    use HasFactory;

    protected $fillable = [
        'import_run_id',
        'legacy_source_dataset',
        'legacy_source_collection',
        'legacy_source_record_ref',
        'record_fingerprint',
        'is_synthetic',
        'evidence_classification',
        'is_held',
        'conflict_reason',
        'conflict_details',
        'member_id',
        'historical_member_name',
        'historical_pma_number',
        'historical_prc_number',
        'fiscal_year_id',
        'covered_period_label',
        'control_number_literal',
        'control_number_normalized',
        'return_source_reference',
        'return_date',
        'return_date_unknown',
        'issued_date',
        'issued_date_unknown',
        'send_channel',
        'send_recipient_summary',
        'send_reference',
        'sent_at',
        'send_date_unknown',
        'communication_notes',
        'artifact_disk',
        'artifact_storage_key',
        'artifact_original_filename',
        'artifact_mime_type',
        'artifact_size_bytes',
        'artifact_sha256',
        'artifact_verified_at',
        'provenance_notes',
        'source_metadata',
    ];

    protected $casts = [
        'is_synthetic' => 'boolean',
        'evidence_classification' => HistoricalCogsEvidenceClassification::class,
        'is_held' => 'boolean',
        'conflict_reason' => HistoricalCogsConflictReason::class,
        'return_date' => 'immutable_date',
        'return_date_unknown' => 'boolean',
        'issued_date' => 'immutable_date',
        'issued_date_unknown' => 'boolean',
        'sent_at' => 'immutable_datetime',
        'send_date_unknown' => 'boolean',
        'artifact_size_bytes' => 'integer',
        'artifact_verified_at' => 'immutable_datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Historical COGS evidence records are immutable and cannot be updated.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Historical COGS evidence records are immutable and cannot be deleted.');
        });
    }

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    protected function conflictDetails(): Attribute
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
    protected function sourceMetadata(): Attribute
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

    public function isIssuedOriginal(): bool
    {
        return $this->evidence_classification === HistoricalCogsEvidenceClassification::IssuedOriginal
            && ! $this->is_held
            && $this->artifact_disk !== null
            && $this->artifact_storage_key !== null
            && $this->artifact_sha256 !== null;
    }

    /** @return BelongsTo<HistoricalCogsImportRun, $this> */
    public function importRun(): BelongsTo
    {
        return $this->belongsTo(HistoricalCogsImportRun::class, 'import_run_id');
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
}
