<?php

namespace App\Models;

use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property CarbonImmutable $occurred_at
 * @property LegacyDiscrepancyClassification $previous_classification
 * @property LegacyDiscrepancyClassification $new_classification
 * @property LegacyDiscrepancyDispositionStatus $previous_status
 * @property LegacyDiscrepancyDispositionStatus $new_status
 */
class LegacyDiscrepancyDisposition extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'discrepancy_id',
        'actor_user_id',
        'occurred_at',
        'previous_classification',
        'new_classification',
        'previous_status',
        'new_status',
        'rationale',
        'external_authority_reference',
    ];

    protected $casts = [
        'occurred_at' => 'immutable_datetime',
        'previous_classification' => LegacyDiscrepancyClassification::class,
        'new_classification' => LegacyDiscrepancyClassification::class,
        'previous_status' => LegacyDiscrepancyDispositionStatus::class,
        'new_status' => LegacyDiscrepancyDispositionStatus::class,
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Legacy discrepancy disposition audit entries are immutable and cannot be updated.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Legacy discrepancy disposition audit entries are immutable and cannot be deleted.');
        });
    }

    /** @return BelongsTo<LegacyReconciliationDiscrepancy, $this> */
    public function discrepancy(): BelongsTo
    {
        return $this->belongsTo(LegacyReconciliationDiscrepancy::class, 'discrepancy_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
