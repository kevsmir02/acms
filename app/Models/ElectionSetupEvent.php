<?php

namespace App\Models;

use App\Enums\ElectionSetupEventType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property ElectionSetupEventType $event_type
 * @property CarbonImmutable $occurred_at
 * @property array<string, mixed>|null $before_snapshot
 * @property array<string, mixed> $after_snapshot
 */
class ElectionSetupEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'election_id',
        'actor_user_id',
        'event_type',
        'subject_type',
        'subject_id',
        'occurred_at',
        'authority_reference',
        'change_reason',
        'before_snapshot',
        'after_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'event_type' => ElectionSetupEventType::class,
            'occurred_at' => 'immutable_datetime',
            'before_snapshot' => 'array',
            'after_snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Election setup audit events are immutable and cannot be updated.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Election setup audit events are immutable and cannot be deleted.');
        });
    }

    /** @return BelongsTo<Election, $this> */
    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class, 'election_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
