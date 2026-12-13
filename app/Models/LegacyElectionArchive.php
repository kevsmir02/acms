<?php

namespace App\Models;

use App\Enums\LegacyElectionCustodyStatus;
use App\Enums\LegacyElectionRosterDisposition;
use Carbon\CarbonImmutable;
use Database\Factories\LegacyElectionArchiveFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property LegacyElectionRosterDisposition $roster_disposition
 * @property LegacyElectionCustodyStatus $custody_status
 * @property list<string> $authority_gates
 * @property array<string, mixed> $recorded_result_summary
 * @property CarbonImmutable $preserved_at
 */
class LegacyElectionArchive extends Model
{
    /** @use HasFactory<LegacyElectionArchiveFactory> */
    use HasFactory;

    protected $fillable = [
        'batch_id',
        'last_conversion_run_id',
        'stable_election_key',
        'source_dataset_id',
        'source_version',
        'source_election_ref',
        'manifest_sha256',
        'election_year',
        'title',
        'source_platform_label',
        'is_synthetic',
        'roster_disposition',
        'roster_absent_reason',
        'roster_entry_count',
        'uses_current_roster_substitution',
        'converts_participation_to_eligibility',
        'certification_inferred',
        'named_ballot_access_restricted',
        'custody_status',
        'authority_gates',
        'recorded_candidate_count',
        'unresolved_candidate_count',
        'recorded_ballot_count',
        'repeated_choice_ballot_count',
        'repeated_group_count',
        'total_recorded_selections',
        'recorded_result_summary',
        'evidence_fingerprint',
        'preserved_at',
    ];

    protected $casts = [
        'election_year' => 'integer',
        'is_synthetic' => 'boolean',
        'roster_disposition' => LegacyElectionRosterDisposition::class,
        'roster_entry_count' => 'integer',
        'uses_current_roster_substitution' => 'boolean',
        'converts_participation_to_eligibility' => 'boolean',
        'certification_inferred' => 'boolean',
        'named_ballot_access_restricted' => 'boolean',
        'custody_status' => LegacyElectionCustodyStatus::class,
        'authority_gates' => 'array',
        'recorded_candidate_count' => 'integer',
        'unresolved_candidate_count' => 'integer',
        'recorded_ballot_count' => 'integer',
        'repeated_choice_ballot_count' => 'integer',
        'repeated_group_count' => 'integer',
        'total_recorded_selections' => 'integer',
        'preserved_at' => 'immutable_datetime',
    ];

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    protected function recordedResultSummary(): Attribute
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

    /** @return BelongsTo<LegacyImportBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(LegacyImportBatch::class, 'batch_id');
    }

    /** @return BelongsTo<LegacyConversionRun, $this> */
    public function lastConversionRun(): BelongsTo
    {
        return $this->belongsTo(LegacyConversionRun::class, 'last_conversion_run_id');
    }

    /** @return HasMany<LegacyElectionArchiveCandidate, $this> */
    public function candidates(): HasMany
    {
        return $this->hasMany(LegacyElectionArchiveCandidate::class, 'election_archive_id')
            ->orderBy('is_unresolved')
            ->orderBy('legacy_candidate_id')
            ->orderBy('id');
    }

    /** @return HasMany<LegacyElectionArchiveRosterEntry, $this> */
    public function rosterEntries(): HasMany
    {
        return $this->hasMany(LegacyElectionArchiveRosterEntry::class, 'election_archive_id')
            ->orderBy('legacy_roster_id')
            ->orderBy('id');
    }

    /** @return HasMany<LegacyElectionArchiveCount, $this> */
    public function counts(): HasMany
    {
        return $this->hasMany(LegacyElectionArchiveCount::class, 'election_archive_id')
            ->orderBy('count_scope')
            ->orderByDesc('recorded_count')
            ->orderBy('legacy_group_key')
            ->orderBy('id');
    }

    /** @return HasMany<LegacyElectionArchiveBallotEvidence, $this> */
    public function ballotEvidences(): HasMany
    {
        return $this->hasMany(LegacyElectionArchiveBallotEvidence::class, 'election_archive_id')
            ->orderBy('legacy_ballot_id')
            ->orderBy('id');
    }

    /** @return HasMany<LegacyElectionArchiveRunItem, $this> */
    public function runItems(): HasMany
    {
        return $this->hasMany(LegacyElectionArchiveRunItem::class, 'election_archive_id')
            ->orderByDesc('processed_at')
            ->orderByDesc('id');
    }
}
