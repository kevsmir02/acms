<?php

namespace App\Models;

use App\Enums\ElectionPreparationStatus;
use App\Enums\ElectionVotingStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ElectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property CarbonImmutable $voting_opens_at
 * @property CarbonImmutable $voting_closes_at
 * @property ElectionPreparationStatus $preparation_status
 * @property ElectionVotingStatus $voting_status
 * @property CarbonImmutable|null $prepared_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Election extends Model
{
    /** @use HasFactory<ElectionFactory> */
    use HasFactory;

    protected $fillable = [
        'election_code',
        'title',
        'scope_label',
        'authority_source',
        'authority_reference',
        'setup_notes',
        'voting_opens_at',
        'voting_closes_at',
        'preparation_status',
        'voting_status',
        'prepared_at',
        'prepared_by_user_id',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'voting_opens_at' => 'immutable_datetime',
            'voting_closes_at' => 'immutable_datetime',
            'preparation_status' => ElectionPreparationStatus::class,
            'voting_status' => ElectionVotingStatus::class,
            'prepared_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<ElectionPosition, $this> */
    public function positions(): HasMany
    {
        return $this->hasMany(ElectionPosition::class, 'election_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /** @return HasMany<ElectionCandidate, $this> */
    public function candidates(): HasMany
    {
        return $this->hasMany(ElectionCandidate::class, 'election_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /** @return HasMany<ElectionSetupEvent, $this> */
    public function setupEvents(): HasMany
    {
        return $this->hasMany(ElectionSetupEvent::class, 'election_id')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');
    }

    /** @return BelongsTo<User, $this> */
    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by_user_id');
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
        return $this->preparation_status === ElectionPreparationStatus::Draft;
    }

    public function isPrepared(): bool
    {
        return $this->preparation_status === ElectionPreparationStatus::Prepared;
    }

    public function manilaYear(): int
    {
        return (int) $this->voting_opens_at->setTimezone('Asia/Manila')->format('Y');
    }

    public static function existsWithCanonicalCode(string $code, ?int $ignoreElectionId = null): bool
    {
        $normalized = mb_strtolower(trim($code));

        $query = static::query()
            ->whereRaw('LOWER(BTRIM(election_code)) = ?', [$normalized]);

        if ($ignoreElectionId !== null) {
            $query->where('id', '!=', $ignoreElectionId);
        }

        return $query->exists();
    }
}
