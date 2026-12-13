<?php

namespace App\Models;

use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionScope;
use Carbon\CarbonImmutable;
use Database\Factories\LegacyConversionRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property LegacyConversionScope $conversion_scope
 * @property LegacyConversionRunStatus $status
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $interrupted_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $failed_at
 */
class LegacyConversionRun extends Model
{
    /** @use HasFactory<LegacyConversionRunFactory> */
    use HasFactory;

    protected $fillable = [
        'batch_id',
        'conversion_scope',
        'mapping_version',
        'is_synthetic',
        'source_dataset_id',
        'source_sha256',
        'input_snapshot_sha256',
        'dispositions_snapshot_sha256',
        'authorization_reference',
        'initiated_by_user_id',
        'status',
        'total_units_count',
        'converted_units_count',
        'reused_units_count',
        'held_units_count',
        'excluded_units_count',
        'failed_units_count',
        'last_processed_cursor',
        'resumed_count',
        'failure_summary',
        'started_at',
        'interrupted_at',
        'completed_at',
        'failed_at',
    ];

    protected $casts = [
        'conversion_scope' => LegacyConversionScope::class,
        'is_synthetic' => 'boolean',
        'status' => LegacyConversionRunStatus::class,
        'total_units_count' => 'integer',
        'converted_units_count' => 'integer',
        'reused_units_count' => 'integer',
        'held_units_count' => 'integer',
        'excluded_units_count' => 'integer',
        'failed_units_count' => 'integer',
        'resumed_count' => 'integer',
        'started_at' => 'immutable_datetime',
        'interrupted_at' => 'immutable_datetime',
        'completed_at' => 'immutable_datetime',
        'failed_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<LegacyImportBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(LegacyImportBatch::class, 'batch_id');
    }

    /** @return BelongsTo<User, $this> */
    public function initiatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by_user_id');
    }

    /** @return HasMany<LegacyConversionUnit, $this> */
    public function units(): HasMany
    {
        return $this->hasMany(LegacyConversionUnit::class, 'conversion_run_id')
            ->orderBy('legacy_source_collection')
            ->orderBy('legacy_source_record_ref')
            ->orderBy('id');
    }

    /** @return HasMany<LegacyMediaRecoveryItem, $this> */
    public function mediaRecoveryItems(): HasMany
    {
        return $this->hasMany(LegacyMediaRecoveryItem::class, 'conversion_run_id')
            ->orderBy('media_category')
            ->orderBy('manifest_entry_key')
            ->orderBy('id');
    }

    /** @return HasMany<LegacyElectionArchiveRunItem, $this> */
    public function electionArchiveRunItems(): HasMany
    {
        return $this->hasMany(LegacyElectionArchiveRunItem::class, 'conversion_run_id')
            ->orderBy('stable_election_key')
            ->orderBy('id');
    }
}
