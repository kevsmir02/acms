<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * @property CarbonImmutable $submitted_at
 * @property CarbonImmutable $created_at
 */
class ElectionBallot extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'election_id',
        'ballot_uuid',
        'submitted_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Cast election ballots are immutable.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Cast election ballots are immutable.');
        });
    }

    /** @return BelongsTo<Election, $this> */
    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class, 'election_id');
    }

    /** @return HasMany<ElectionBallotSelection, $this> */
    public function selections(): HasMany
    {
        return $this->hasMany(ElectionBallotSelection::class, 'election_ballot_id');
    }
}
