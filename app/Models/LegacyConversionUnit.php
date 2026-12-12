<?php

namespace App\Models;

use App\Enums\LegacyConversionUnitStatus;
use App\Enums\LegacySourceCollection;
use Carbon\CarbonImmutable;
use Database\Factories\LegacyConversionUnitFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property LegacySourceCollection $legacy_source_collection
 * @property LegacyConversionUnitStatus $status
 * @property array<string, mixed> $mapping_metadata
 * @property CarbonImmutable|null $processed_at
 */
class LegacyConversionUnit extends Model
{
    /** @use HasFactory<LegacyConversionUnitFactory> */
    use HasFactory;

    protected $fillable = [
        'conversion_run_id',
        'batch_id',
        'staged_record_id',
        'legacy_source_dataset',
        'legacy_source_collection',
        'legacy_source_record_ref',
        'unit_key',
        'input_payload_sha256',
        'mapping_version',
        'status',
        'converted_target_type',
        'converted_target_id',
        'hold_or_failure_code',
        'hold_or_failure_reason',
        'mapping_metadata',
        'processed_at',
    ];

    protected $casts = [
        'legacy_source_collection' => LegacySourceCollection::class,
        'status' => LegacyConversionUnitStatus::class,
        'converted_target_id' => 'integer',
        'processed_at' => 'immutable_datetime',
    ];

    /**
     * @return Attribute<array<string, mixed>, array<string, mixed>>
     */
    protected function mappingMetadata(): Attribute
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

    /** @return BelongsTo<LegacyConversionRun, $this> */
    public function conversionRun(): BelongsTo
    {
        return $this->belongsTo(LegacyConversionRun::class, 'conversion_run_id');
    }

    /** @return BelongsTo<LegacyImportBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(LegacyImportBatch::class, 'batch_id');
    }

    /** @return BelongsTo<LegacyStagedRecord, $this> */
    public function stagedRecord(): BelongsTo
    {
        return $this->belongsTo(LegacyStagedRecord::class, 'staged_record_id');
    }
}
