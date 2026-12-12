<?php

namespace App\Models;

use App\Enums\ElectionVoterRollVersionStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ElectionVoterRollVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * @property ElectionVoterRollVersionStatus $status
 * @property bool $is_current
 * @property array<string, int|null>|null $effective_changes_snapshot
 * @property CarbonImmutable|null $frozen_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class ElectionVoterRollVersion extends Model
{
    /** @use HasFactory<ElectionVoterRollVersionFactory> */
    use HasFactory;

    protected $fillable = [
        'election_id',
        'version_number',
        'status',
        'is_current',
        'parent_version_id',
        'list_source',
        'authority_reference',
        'change_summary',
        'effective_changes_snapshot',
        'frozen_at',
        'frozen_by_user_id',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'status' => ElectionVoterRollVersionStatus::class,
            'is_current' => 'boolean',
            'effective_changes_snapshot' => 'array',
            'frozen_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(static function (self $version): void {
            if ($version->getOriginal('status') === ElectionVoterRollVersionStatus::Frozen
                || $version->status === ElectionVoterRollVersionStatus::Frozen) {
                throw new LogicException('Frozen election voter roll versions are immutable and cannot be deleted.');
            }
        });
    }

    /** @return BelongsTo<Election, $this> */
    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class, 'election_id');
    }

    /** @return BelongsTo<self, $this> */
    public function parentVersion(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_version_id');
    }

    /** @return HasMany<ElectionVoterRollEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(ElectionVoterRollEntry::class, 'election_voter_roll_version_id')
            ->orderBy('id');
    }

    /** @return HasMany<ElectionVoterRollEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ElectionVoterRollEvent::class, 'election_voter_roll_version_id')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');
    }

    /** @return BelongsTo<User, $this> */
    public function frozenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'frozen_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function isDraft(): bool
    {
        return $this->status === ElectionVoterRollVersionStatus::Draft;
    }

    public function isFrozen(): bool
    {
        return $this->status === ElectionVoterRollVersionStatus::Frozen;
    }
}
