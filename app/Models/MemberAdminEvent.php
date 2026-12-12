<?php

namespace App\Models;

use App\Enums\MemberAdminEventType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property MemberAdminEventType $event_type
 * @property CarbonImmutable $occurred_at
 * @property list<string> $changed_fields
 * @property array<string, mixed>|null $prior_values
 * @property array<string, mixed>|null $new_values
 * @property bool $is_protected_change
 */
class MemberAdminEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'actor_user_id',
        'member_id',
        'event_type',
        'occurred_at',
        'changed_fields',
        'prior_values',
        'new_values',
        'external_approval_reference',
        'change_reason',
        'is_protected_change',
    ];

    protected $casts = [
        'event_type' => MemberAdminEventType::class,
        'occurred_at' => 'immutable_datetime',
        'changed_fields' => 'array',
        'prior_values' => 'array',
        'new_values' => 'array',
        'is_protected_change' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Member admin audit events are immutable and cannot be updated.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Member admin audit events are immutable and cannot be deleted.');
        });
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }
}
