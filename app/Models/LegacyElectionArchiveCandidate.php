<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, mixed> $preserved_metadata
 */
class LegacyElectionArchiveCandidate extends Model
{
    protected $fillable = [
        'election_archive_id',
        'legacy_candidate_id',
        'legacy_position_code',
        'legacy_position_title',
        'candidate_name',
        'is_unresolved',
        'unresolved_reason',
        'matched_member_legacy_ref',
        'preserved_metadata',
    ];

    protected $casts = [
        'is_unresolved' => 'boolean',
    ];

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    protected function preservedMetadata(): Attribute
    {
        return Attribute::make(
            get: static function (mixed $value): array {
                if (! is_string($value) || $value === '') {
                    return [];
                }

                $decoded = json_decode($value, true);

                return is_array($decoded) && ! array_is_list($decoded) ? $decoded : [];
            },
            set: static function (mixed $value): string {
                if (! is_array($value) || $value === []) {
                    return '{}';
                }

                return json_encode($value, JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT);
            },
        );
    }

    /** @return BelongsTo<LegacyElectionArchive, $this> */
    public function electionArchive(): BelongsTo
    {
        return $this->belongsTo(LegacyElectionArchive::class, 'election_archive_id');
    }
}
