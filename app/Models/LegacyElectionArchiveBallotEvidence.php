<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property list<string> $repeated_candidate_ids
 * @property list<string> $unresolved_candidate_ids
 */
class LegacyElectionArchiveBallotEvidence extends Model
{
    protected $table = 'legacy_election_archive_ballot_evidences';

    protected $fillable = [
        'election_archive_id',
        'legacy_ballot_id',
        'custody_scope',
        'named_voter_redacted',
        'has_repeated_choices',
        'has_unresolved_candidates',
        'selection_count',
        'distinct_candidate_count',
        'repeated_candidate_ids',
        'unresolved_candidate_ids',
        'source_cast_at_raw',
        'sealed_evidence_disk',
        'sealed_evidence_storage_key',
        'sealed_evidence_sha256',
        'sealed_evidence_size_bytes',
        'evidence_fingerprint',
    ];

    protected $casts = [
        'named_voter_redacted' => 'boolean',
        'has_repeated_choices' => 'boolean',
        'has_unresolved_candidates' => 'boolean',
        'selection_count' => 'integer',
        'distinct_candidate_count' => 'integer',
        'repeated_candidate_ids' => 'array',
        'unresolved_candidate_ids' => 'array',
        'sealed_evidence_size_bytes' => 'integer',
    ];

    /** @return BelongsTo<LegacyElectionArchive, $this> */
    public function electionArchive(): BelongsTo
    {
        return $this->belongsTo(LegacyElectionArchive::class, 'election_archive_id');
    }
}
