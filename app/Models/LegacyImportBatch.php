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
 * @property list<array{collection: string, recordedStatus: string|null, recordCount: int, totalAmount: string|null}> $source_control_totals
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
        'source_control_totals',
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

    /**
     * @return Attribute<
     *     list<array{collection: string, recordedStatus: string|null, recordCount: int, totalAmount: string|null}>,
     *     list<array{collection: string, recordedStatus: string|null, recordCount: int, totalAmount: string|null}>
     * >
     */
    protected function sourceControlTotals(): Attribute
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

                /** @var list<array{collection: string, recordedStatus: string|null, recordCount: int, totalAmount: string|null}> $totals */
                $totals = [];

                foreach ($decoded as $entry) {
                    if (! is_array($entry)) {
                        continue;
                    }

                    $collection = $entry['collection'] ?? null;
                    $recordedStatus = $entry['recordedStatus'] ?? null;
                    $recordCount = $entry['recordCount'] ?? null;
                    $totalAmount = $entry['totalAmount'] ?? null;

                    if (! is_string($collection) || trim($collection) === '') {
                        continue;
                    }

                    if ($recordedStatus !== null && ! is_string($recordedStatus)) {
                        continue;
                    }

                    if (! is_int($recordCount) || $recordCount < 0) {
                        continue;
                    }

                    if ($totalAmount !== null) {
                        if (! is_string($totalAmount) || preg_match('/^-?\d+\.\d{2}$/', trim($totalAmount)) !== 1) {
                            continue;
                        }

                        $totalAmount = trim($totalAmount);

                        if ($totalAmount === '-0.00') {
                            $totalAmount = '0.00';
                        }
                    }

                    $totals[] = [
                        'collection' => trim($collection),
                        'recordedStatus' => $recordedStatus === null ? null : (trim($recordedStatus) === '' ? null : trim($recordedStatus)),
                        'recordCount' => $recordCount,
                        'totalAmount' => $totalAmount,
                    ];
                }

                usort($totals, static function (array $left, array $right): int {
                    $leftKey = $left['collection'].'::'.($left['recordedStatus'] ?? '__NULL__');
                    $rightKey = $right['collection'].'::'.($right['recordedStatus'] ?? '__NULL__');

                    return strcmp($leftKey, $rightKey);
                });

                return $totals;
            },
            set: static function (mixed $value): string {
                if (! is_array($value) || $value === []) {
                    return '[]';
                }

                return json_encode(array_values($value), JSON_THROW_ON_ERROR);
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

    /** @return HasMany<LegacyConversionRun, $this> */
    public function conversionRuns(): HasMany
    {
        return $this->hasMany(LegacyConversionRun::class, 'batch_id')
            ->orderByDesc('started_at')
            ->orderByDesc('id');
    }

    /** @return HasMany<LegacyMediaArtifact, $this> */
    public function mediaArtifacts(): HasMany
    {
        return $this->hasMany(LegacyMediaArtifact::class, 'batch_id')
            ->orderBy('media_category')
            ->orderBy('manifest_entry_key')
            ->orderBy('id');
    }

    /** @return HasMany<LegacyElectionArchive, $this> */
    public function electionArchives(): HasMany
    {
        return $this->hasMany(LegacyElectionArchive::class, 'batch_id')
            ->orderByDesc('election_year')
            ->orderBy('stable_election_key')
            ->orderBy('id');
    }
}
