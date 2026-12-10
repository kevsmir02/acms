<?php

namespace App\Models;

use App\Enums\LegacyImportBatchStatus;
use Database\Factories\LegacyImportBatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LegacyImportBatch extends Model
{
    /** @use HasFactory<LegacyImportBatchFactory> */
    use HasFactory;

    protected $fillable = [
        'dataset_id',
        'source_label',
        'source_sha256',
        'is_synthetic',
        'staged_at',
        'initiated_by_user_id',
        'status',
        'source_record_count',
        'staged_record_count',
        'converted_record_count',
    ];

    protected $casts = [
        'is_synthetic' => 'boolean',
        'staged_at' => 'immutable_datetime',
        'status' => LegacyImportBatchStatus::class,
        'source_record_count' => 'integer',
        'staged_record_count' => 'integer',
        'converted_record_count' => 'integer',
    ];

    /** @return BelongsTo<User, $this> */
    public function initiatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by_user_id');
    }

    /** @return HasMany<LegacyStagedRecord, $this> */
    public function stagedRecords(): HasMany
    {
        return $this->hasMany(LegacyStagedRecord::class, 'batch_id');
    }

    /** @return HasMany<LegacyReconciliationDiscrepancy, $this> */
    public function discrepancies(): HasMany
    {
        return $this->hasMany(LegacyReconciliationDiscrepancy::class, 'batch_id');
    }
}
