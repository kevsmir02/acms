<?php

namespace App\Models;

use App\Enums\ReturnedControlBatchApplyRunStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ReturnedControlBatchApplyRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property ReturnedControlBatchApplyRunStatus $status
 * @property list<int> $selected_row_ids
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $finished_at
 */
class ReturnedControlBatchApplyRun extends Model
{
    /** @use HasFactory<ReturnedControlBatchApplyRunFactory> */
    use HasFactory;

    protected $fillable = [
        'batch_id',
        'applied_by_user_id',
        'status',
        'selected_row_ids',
        'selected_row_count',
        'processed_row_count',
        'applied_count',
        'unchanged_count',
        'conflicted_count',
        'failed_count',
        'last_processed_row_id',
        'interruption_reason',
        'started_at',
        'finished_at',
        'idempotency_key',
        'request_fingerprint',
    ];

    protected $casts = [
        'status' => ReturnedControlBatchApplyRunStatus::class,
        'selected_row_ids' => 'array',
        'selected_row_count' => 'integer',
        'processed_row_count' => 'integer',
        'applied_count' => 'integer',
        'unchanged_count' => 'integer',
        'conflicted_count' => 'integer',
        'failed_count' => 'integer',
        'last_processed_row_id' => 'integer',
        'started_at' => 'immutable_datetime',
        'finished_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<ReturnedControlBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ReturnedControlBatch::class, 'batch_id');
    }

    /** @return BelongsTo<User, $this> */
    public function appliedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by_user_id');
    }

    /** @return HasMany<ReturnedControlBatchApplyItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ReturnedControlBatchApplyItem::class, 'apply_run_id')
            ->orderBy('id');
    }
}
