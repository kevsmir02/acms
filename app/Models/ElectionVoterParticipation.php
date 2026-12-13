<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property CarbonImmutable $confirmed_at
 * @property CarbonImmutable $created_at
 */
class ElectionVoterParticipation extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'election_id',
        'member_id',
        'voter_roll_version_id',
        'voter_roll_entry_id',
        'submitted_by_user_id',
        'confirmed_at',
        'receipt_reference',
        'idempotency_key',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'confirmed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Election voter participation records are immutable.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Election voter participation records are immutable.');
        });
    }

    /** @return BelongsTo<Election, $this> */
    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class, 'election_id');
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    /** @return BelongsTo<ElectionVoterRollVersion, $this> */
    public function voterRollVersion(): BelongsTo
    {
        return $this->belongsTo(ElectionVoterRollVersion::class, 'voter_roll_version_id');
    }

    /** @return BelongsTo<ElectionVoterRollEntry, $this> */
    public function voterRollEntry(): BelongsTo
    {
        return $this->belongsTo(ElectionVoterRollEntry::class, 'voter_roll_entry_id');
    }

    /** @return BelongsTo<User, $this> */
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }
}
