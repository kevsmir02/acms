<?php

namespace App\Models;

use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacySourceCollection;
use Database\Factories\LegacyReconciliationDiscrepancyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property array<string, mixed> $details
 */
class LegacyReconciliationDiscrepancy extends Model
{
    /** @use HasFactory<LegacyReconciliationDiscrepancyFactory> */
    use HasFactory;

    protected $fillable = [
        'batch_id',
        'staged_record_id',
        'legacy_source_collection',
        'legacy_source_record_ref',
        'discrepancy_code',
        'classification',
        'disposition_status',
        'summary',
        'details',
        'detected_at',
    ];

    protected $casts = [
        'legacy_source_collection' => LegacySourceCollection::class,
        'discrepancy_code' => LegacyDiscrepancyCode::class,
        'classification' => LegacyDiscrepancyClassification::class,
        'disposition_status' => LegacyDiscrepancyDispositionStatus::class,
        'details' => 'array',
        'detected_at' => 'immutable_datetime',
    ];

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

    /** @return HasMany<LegacyDiscrepancyDisposition, $this> */
    public function dispositions(): HasMany
    {
        return $this->hasMany(LegacyDiscrepancyDisposition::class, 'discrepancy_id')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');
    }
}
