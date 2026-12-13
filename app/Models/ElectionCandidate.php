<?php

namespace App\Models;

use App\Enums\ElectionCandidateStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ElectionCandidateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property ElectionCandidateStatus $status
 * @property int $sort_order
 * @property CarbonImmutable|null $status_changed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class ElectionCandidate extends Model
{
    /** @use HasFactory<ElectionCandidateFactory> */
    use HasFactory;

    protected $fillable = [
        'election_id',
        'election_position_id',
        'member_id',
        'display_name',
        'candidate_code',
        'biography',
        'photo_disk',
        'photo_storage_key',
        'photo_original_filename',
        'photo_mime_type',
        'photo_size_bytes',
        'photo_sha256',
        'status',
        'replaced_by_candidate_id',
        'sort_order',
        'approval_source',
        'approval_reference',
        'status_changed_at',
        'status_change_reason',
        'status_change_authority_reference',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => ElectionCandidateStatus::class,
            'sort_order' => 'integer',
            'photo_size_bytes' => 'integer',
            'status_changed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Election, $this> */
    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class, 'election_id');
    }

    /** @return BelongsTo<ElectionPosition, $this> */
    public function position(): BelongsTo
    {
        return $this->belongsTo(ElectionPosition::class, 'election_position_id');
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    /** @return BelongsTo<self, $this> */
    public function replacedByCandidate(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by_candidate_id');
    }

    /** @return HasOne<self, $this> */
    public function replacesCandidate(): HasOne
    {
        return $this->hasOne(self::class, 'replaced_by_candidate_id');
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

    public function isActive(): bool
    {
        return $this->status === ElectionCandidateStatus::Active;
    }

    public function hasPhoto(): bool
    {
        return $this->photo_disk !== null
            && $this->photo_storage_key !== null
            && $this->photo_mime_type !== null;
    }
}
