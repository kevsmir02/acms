<?php

namespace App\Models;

use App\Enums\ReturnedControlBatchApplyOutcome;
use Carbon\CarbonImmutable;
use Database\Factories\ReturnedControlBatchApplyItemFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property ReturnedControlBatchApplyOutcome $outcome
 * @property array<string, mixed> $details
 * @property CarbonImmutable $processed_at
 */
class ReturnedControlBatchApplyItem extends Model
{
    /** @use HasFactory<ReturnedControlBatchApplyItemFactory> */
    use HasFactory;

    protected $fillable = [
        'apply_run_id',
        'batch_id',
        'batch_row_id',
        'outcome',
        'reason_code',
        'outcome_message',
        'returned_control_number_id',
        'cogs_certificate_id',
        'details',
        'processed_at',
    ];

    protected $casts = [
        'outcome' => ReturnedControlBatchApplyOutcome::class,
        'processed_at' => 'immutable_datetime',
    ];

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    protected function details(): Attribute
    {
        return Attribute::make(
            get: static function (mixed $value): array {
                if (is_array($value)) {
                    return $value;
                }

                if (! is_string($value) || trim($value) === '') {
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

    /** @return BelongsTo<ReturnedControlBatchApplyRun, $this> */
    public function applyRun(): BelongsTo
    {
        return $this->belongsTo(ReturnedControlBatchApplyRun::class, 'apply_run_id');
    }

    /** @return BelongsTo<ReturnedControlBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ReturnedControlBatch::class, 'batch_id');
    }

    /** @return BelongsTo<ReturnedControlBatchRow, $this> */
    public function batchRow(): BelongsTo
    {
        return $this->belongsTo(ReturnedControlBatchRow::class, 'batch_row_id');
    }

    /** @return BelongsTo<ReturnedControlNumber, $this> */
    public function returnedControlNumber(): BelongsTo
    {
        return $this->belongsTo(ReturnedControlNumber::class, 'returned_control_number_id');
    }

    /** @return BelongsTo<CogsCertificate, $this> */
    public function cogsCertificate(): BelongsTo
    {
        return $this->belongsTo(CogsCertificate::class, 'cogs_certificate_id');
    }
}
