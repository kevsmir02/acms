<?php

namespace App\Models;

use App\Enums\LegacyElectionCountScope;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property LegacyElectionCountScope $count_scope
 * @property list<string>|null $repeated_member_ids
 * @property array<string, mixed> $preserved_metadata
 */
class LegacyElectionArchiveCount extends Model
{
    protected $fillable = [
        'election_archive_id',
        'count_scope',
        'legacy_group_key',
        'legacy_candidate_id',
        'archive_candidate_id',
        'is_unresolved_candidate',
        'legacy_position_code',
        'group_label',
        'recorded_count',
        'ballot_occurrences_count',
        'repeated_member_ids',
        'recorded_source_status',
        'is_inferred_winner',
        'preserved_metadata',
    ];

    protected $casts = [
        'count_scope' => LegacyElectionCountScope::class,
        'is_unresolved_candidate' => 'boolean',
        'recorded_count' => 'integer',
        'ballot_occurrences_count' => 'integer',
        'repeated_member_ids' => 'array',
        'is_inferred_winner' => 'boolean',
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

    /** @return BelongsTo<LegacyElectionArchiveCandidate, $this> */
    public function archiveCandidate(): BelongsTo
    {
        return $this->belongsTo(LegacyElectionArchiveCandidate::class, 'archive_candidate_id');
    }
}
