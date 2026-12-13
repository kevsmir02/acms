<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ElectionPositionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $seat_count
 * @property int $sort_order
 * @property bool $is_active
 * @property CarbonImmutable|null $deactivated_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class ElectionPosition extends Model
{
    /** @use HasFactory<ElectionPositionFactory> */
    use HasFactory;

    protected $fillable = [
        'election_id',
        'title',
        'seat_count',
        'sort_order',
        'authority_reference',
        'is_active',
        'deactivated_at',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'seat_count' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'deactivated_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Election, $this> */
    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class, 'election_id');
    }

    /** @return HasMany<ElectionCandidate, $this> */
    public function candidates(): HasMany
    {
        return $this->hasMany(ElectionCandidate::class, 'election_position_id')
            ->orderBy('sort_order')
            ->orderBy('id');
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

    public static function existsActiveWithCanonicalTitle(
        int $electionId,
        string $title,
        ?int $ignorePositionId = null,
    ): bool {
        $normalized = mb_strtolower(trim($title));

        $query = static::query()
            ->where('election_id', $electionId)
            ->where('is_active', true)
            ->whereRaw('LOWER(BTRIM(title)) = ?', [$normalized]);

        if ($ignorePositionId !== null) {
            $query->where('id', '!=', $ignorePositionId);
        }

        return $query->exists();
    }
}
