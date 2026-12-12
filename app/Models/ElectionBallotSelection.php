<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property CarbonImmutable $created_at
 */
class ElectionBallotSelection extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'election_id',
        'election_ballot_id',
        'election_position_id',
        'election_candidate_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Cast election ballot selections are immutable.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Cast election ballot selections are immutable.');
        });
    }

    /** @return BelongsTo<Election, $this> */
    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class, 'election_id');
    }

    /** @return BelongsTo<ElectionBallot, $this> */
    public function ballot(): BelongsTo
    {
        return $this->belongsTo(ElectionBallot::class, 'election_ballot_id');
    }

    /** @return BelongsTo<ElectionPosition, $this> */
    public function position(): BelongsTo
    {
        return $this->belongsTo(ElectionPosition::class, 'election_position_id');
    }

    /** @return BelongsTo<ElectionCandidate, $this> */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(ElectionCandidate::class, 'election_candidate_id');
    }
}
