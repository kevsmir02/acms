<?php

namespace App\Models;

use App\Enums\LegacyMediaCategory;
use App\Enums\LegacyMediaDisposition;
use App\Enums\LegacyMediaRunAction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property LegacyMediaCategory $media_category
 * @property LegacyMediaRunAction $run_action
 * @property LegacyMediaDisposition $disposition
 * @property int $content_version
 * @property array<string, mixed> $metadata
 * @property CarbonImmutable $processed_at
 */
class LegacyMediaRecoveryItem extends Model
{
    protected $fillable = [
        'conversion_run_id',
        'batch_id',
        'media_artifact_id',
        'manifest_entry_key',
        'media_category',
        'source_relative_path',
        'original_basename',
        'content_version',
        'run_action',
        'disposition',
        'reason_code',
        'summary',
        'expected_sha256',
        'actual_sha256',
        'metadata',
        'processed_at',
    ];

    protected $casts = [
        'media_category' => LegacyMediaCategory::class,
        'run_action' => LegacyMediaRunAction::class,
        'disposition' => LegacyMediaDisposition::class,
        'content_version' => 'integer',
        'processed_at' => 'immutable_datetime',
    ];

    /**
     * @return Attribute<array<string, mixed>, array<string, mixed>>
     */
    protected function metadata(): Attribute
    {
        return Attribute::make(
            get: static function (mixed $value): array {
                if (! is_string($value) || $value === '') {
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

    /** @return BelongsTo<LegacyConversionRun, $this> */
    public function conversionRun(): BelongsTo
    {
        return $this->belongsTo(LegacyConversionRun::class, 'conversion_run_id');
    }

    /** @return BelongsTo<LegacyImportBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(LegacyImportBatch::class, 'batch_id');
    }

    /** @return BelongsTo<LegacyMediaArtifact, $this> */
    public function mediaArtifact(): BelongsTo
    {
        return $this->belongsTo(LegacyMediaArtifact::class, 'media_artifact_id');
    }
}
