<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property bool $final_delta_applied
 * @property bool $is_synthetic
 * @property CarbonImmutable $frozen_at
 * @property CarbonImmutable|null $final_delta_applied_at
 */
class MigrationSourceFreeze extends Model
{
    protected $fillable = [
        'dataset_id',
        'rehearsal_run_id',
        'frozen_batch_id',
        'frozen_source_sha256',
        'freeze_digest_sha256',
        'authorization_reference',
        'frozen_by_user_id',
        'frozen_at',
        'final_delta_applied',
        'final_delta_batch_id',
        'final_delta_manifest_sha256',
        'final_delta_applied_by_user_id',
        'final_delta_applied_at',
        'is_synthetic',
    ];

    protected $casts = [
        'final_delta_applied' => 'boolean',
        'is_synthetic' => 'boolean',
        'frozen_at' => 'immutable_datetime',
        'final_delta_applied_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<MigrationRehearsalRun, $this> */
    public function rehearsalRun(): BelongsTo
    {
        return $this->belongsTo(MigrationRehearsalRun::class, 'rehearsal_run_id');
    }

    /** @return BelongsTo<LegacyImportBatch, $this> */
    public function frozenBatch(): BelongsTo
    {
        return $this->belongsTo(LegacyImportBatch::class, 'frozen_batch_id');
    }

    /** @return BelongsTo<LegacyImportBatch, $this> */
    public function finalDeltaBatch(): BelongsTo
    {
        return $this->belongsTo(LegacyImportBatch::class, 'final_delta_batch_id');
    }

    /** @return BelongsTo<User, $this> */
    public function frozenByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'frozen_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function finalDeltaAppliedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'final_delta_applied_by_user_id');
    }
}
