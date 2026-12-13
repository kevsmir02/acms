<?php

namespace App\Models;

use App\Enums\ReturnedControlBatchSourceFormat;
use App\Enums\ReturnedControlBatchStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ReturnedControlBatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property ReturnedControlBatchSourceFormat $source_format
 * @property ReturnedControlBatchStatus $batch_status
 * @property list<array<string, mixed>> $tab_summaries
 * @property list<array<string, mixed>> $period_summaries
 * @property CarbonImmutable $staged_at
 */
class ReturnedControlBatch extends Model
{
    /** @use HasFactory<ReturnedControlBatchFactory> */
    use HasFactory;

    protected $fillable = [
        'batch_label',
        'return_source',
        'return_source_reference',
        'source_format',
        'source_filename',
        'source_sha256',
        'source_size_bytes',
        'batch_status',
        'tab_count',
        'total_row_count',
        'ready_for_review_count',
        'held_count',
        'unsupported_count',
        'multi_report_row_count',
        'repeated_control_row_count',
        'tab_summaries',
        'period_summaries',
        'provenance_notes',
        'staged_by_user_id',
        'staged_at',
        'idempotency_key',
        'submission_fingerprint',
    ];

    protected $casts = [
        'source_format' => ReturnedControlBatchSourceFormat::class,
        'batch_status' => ReturnedControlBatchStatus::class,
        'source_size_bytes' => 'integer',
        'tab_count' => 'integer',
        'total_row_count' => 'integer',
        'ready_for_review_count' => 'integer',
        'held_count' => 'integer',
        'unsupported_count' => 'integer',
        'multi_report_row_count' => 'integer',
        'repeated_control_row_count' => 'integer',
        'tab_summaries' => 'array',
        'period_summaries' => 'array',
        'staged_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function stagedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staged_by_user_id');
    }

    /** @return HasMany<ReturnedControlBatchRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(ReturnedControlBatchRow::class, 'batch_id')
            ->orderBy('row_sequence')
            ->orderBy('id');
    }

    /** @return HasMany<ReturnedControlBatchApplyRun, $this> */
    public function applyRuns(): HasMany
    {
        return $this->hasMany(ReturnedControlBatchApplyRun::class, 'batch_id')
            ->orderByDesc('started_at')
            ->orderByDesc('id');
    }
}
