<?php

namespace App\Models;

use App\Enums\ElectionCertificationHoldStatus;
use App\Enums\ElectionCertificationHoldType;
use Carbon\CarbonImmutable;
use Database\Factories\ElectionCertificationHoldFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $election_id
 * @property int|null $election_position_id
 * @property ElectionCertificationHoldType $hold_type
 * @property ElectionCertificationHoldStatus $status
 * @property string $title
 * @property string $summary
 * @property string $authority_reference
 * @property int $opened_by_user_id
 * @property CarbonImmutable $opened_at
 * @property int|null $resolved_by_user_id
 * @property CarbonImmutable|null $resolved_at
 * @property string|null $adjudication_authority_reference
 * @property string|null $adjudication_disposition
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class ElectionCertificationHold extends Model
{
    /** @use HasFactory<ElectionCertificationHoldFactory> */
    use HasFactory;

    protected $fillable = [
        'election_id',
        'election_position_id',
        'hold_type',
        'status',
        'title',
        'summary',
        'authority_reference',
        'opened_by_user_id',
        'opened_at',
        'resolved_by_user_id',
        'resolved_at',
        'adjudication_authority_reference',
        'adjudication_disposition',
    ];

    protected function casts(): array
    {
        return [
            'hold_type' => ElectionCertificationHoldType::class,
            'status' => ElectionCertificationHoldStatus::class,
            'opened_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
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

    /** @return BelongsTo<User, $this> */
    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    public function isOpen(): bool
    {
        return $this->status === ElectionCertificationHoldStatus::Open;
    }

    public function isResolved(): bool
    {
        return $this->status === ElectionCertificationHoldStatus::Resolved;
    }
}
