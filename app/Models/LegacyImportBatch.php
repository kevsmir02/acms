<?php

namespace App\Models;

use App\Enums\LegacyImportBatchStatus;
use Database\Factories\LegacyImportBatchFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property array<string, int> $source_collection_counts
 */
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
        'source_collection_counts',
    ];

    protected $casts = [
        'is_synthetic' => 'boolean',
        'staged_at' => 'immutable_datetime',
        'status' => LegacyImportBatchStatus::class,
        'source_record_count' => 'integer',
        'staged_record_count' => 'integer',
        'converted_record_count' => 'integer',
    ];

    /**
     * @return Attribute<array<string, int>, array<string, int>>
     */
    protected function sourceCollectionCounts(): Attribute
    {
        return Attribute::make(
            get: static function (mixed $value): array {
                if (! is_string($value) || $value === '') {
                    return [];
                }

                $decoded = json_decode($value, true);

                if (! is_array($decoded)) {
                    return [];
                }

                $counts = [];

                foreach ($decoded as $key => $count) {
                    if (is_string($key) && is_int($count) && $count >= 0) {
                        $counts[$key] = $count;
                    }
                }

                ksort($counts);

                return $counts;
            },
            set: static function (mixed $value): string {
                if (! is_array($value) || $value === []) {
                    return '{}';
                }

                return json_encode($value, JSON_THROW_ON_ERROR);
            },
        );
    }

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
