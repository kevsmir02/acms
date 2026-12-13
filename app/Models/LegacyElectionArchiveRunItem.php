<?php

namespace App\Models;

use App\Enums\LegacyElectionArchiveRunAction;
use App\Enums\LegacyElectionRosterDisposition;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property LegacyElectionArchiveRunAction $run_action
 * @property LegacyElectionRosterDisposition $roster_disposition
 * @property CarbonImmutable $processed_at
 */
class LegacyElectionArchiveRunItem extends Model
{
    protected $fillable = [
        'conversion_run_id',
        'election_archive_id',
        'stable_election_key',
        'run_action',
        'roster_disposition',
        'candidate_count',
        'unresolved_candidate_count',
        'ballot_evidence_count',
        'repeated_group_count',
        'summary_message',
        'processed_at',
    ];

    protected $casts = [
        'run_action' => LegacyElectionArchiveRunAction::class,
        'roster_disposition' => LegacyElectionRosterDisposition::class,
        'candidate_count' => 'integer',
        'unresolved_candidate_count' => 'integer',
        'ballot_evidence_count' => 'integer',
        'repeated_group_count' => 'integer',
        'processed_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<LegacyConversionRun, $this> */
    public function conversionRun(): BelongsTo
    {
        return $this->belongsTo(LegacyConversionRun::class, 'conversion_run_id');
    }

    /** @return BelongsTo<LegacyElectionArchive, $this> */
    public function electionArchive(): BelongsTo
    {
        return $this->belongsTo(LegacyElectionArchive::class, 'election_archive_id');
    }
}
