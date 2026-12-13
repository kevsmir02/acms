<?php

namespace App\Models;

use App\Enums\HistoricalCogsImportRunStatus;
use Carbon\CarbonImmutable;
use Database\Factories\HistoricalCogsImportRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property HistoricalCogsImportRunStatus $status
 * @property bool $is_synthetic
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $failed_at
 */
class HistoricalCogsImportRun extends Model
{
    /** @use HasFactory<HistoricalCogsImportRunFactory> */
    use HasFactory;

    protected $fillable = [
        'dataset_id',
        'source_label',
        'manifest_sha256',
        'mapping_version',
        'is_synthetic',
        'authorization_reference',
        'initiated_by_user_id',
        'status',
        'total_records_count',
        'imported_count',
        'unchanged_count',
        'issued_original_count',
        'missing_document_count',
        'conflicting_number_count',
        'communication_only_count',
        'failed_count',
        'last_processed_record_ref',
        'failure_summary',
        'started_at',
        'completed_at',
        'failed_at',
    ];

    protected $casts = [
        'is_synthetic' => 'boolean',
        'status' => HistoricalCogsImportRunStatus::class,
        'total_records_count' => 'integer',
        'imported_count' => 'integer',
        'unchanged_count' => 'integer',
        'issued_original_count' => 'integer',
        'missing_document_count' => 'integer',
        'conflicting_number_count' => 'integer',
        'communication_only_count' => 'integer',
        'failed_count' => 'integer',
        'started_at' => 'immutable_datetime',
        'completed_at' => 'immutable_datetime',
        'failed_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function initiatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by_user_id');
    }

    /** @return HasMany<HistoricalCogsRecord, $this> */
    public function records(): HasMany
    {
        return $this->hasMany(HistoricalCogsRecord::class, 'import_run_id');
    }
}
