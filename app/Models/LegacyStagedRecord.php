<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\LegacyConversionState;
use App\Enums\LegacySourceCollection;
use App\Support\Money\Money;
use Database\Factories\LegacyStagedRecordFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property array<string, mixed> $raw_payload
 * @property Money|null $recorded_amount
 */
class LegacyStagedRecord extends Model
{
    /** @use HasFactory<LegacyStagedRecordFactory> */
    use HasFactory;

    protected $fillable = [
        'batch_id',
        'legacy_source_dataset',
        'legacy_source_collection',
        'legacy_source_record_ref',
        'raw_payload',
        'recorded_status',
        'recorded_amount',
        'conversion_state',
        'converted_target_type',
        'converted_target_id',
    ];

    protected $casts = [
        'legacy_source_collection' => LegacySourceCollection::class,
        'raw_payload' => 'array',
        'recorded_amount' => MoneyCast::class,
        'conversion_state' => LegacyConversionState::class,
        'converted_target_id' => 'integer',
    ];

    /** @return BelongsTo<LegacyImportBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(LegacyImportBatch::class, 'batch_id');
    }

    /** @return HasMany<LegacyReconciliationDiscrepancy, $this> */
    public function discrepancies(): HasMany
    {
        return $this->hasMany(LegacyReconciliationDiscrepancy::class, 'staged_record_id');
    }

    /** @return HasMany<LegacyConversionUnit, $this> */
    public function conversionUnits(): HasMany
    {
        return $this->hasMany(LegacyConversionUnit::class, 'staged_record_id');
    }
}
