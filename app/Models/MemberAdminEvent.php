<?php

namespace App\Models;

use App\Enums\MemberAdminEventType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberAdminEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'actor_user_id',
        'member_id',
        'event_type',
        'occurred_at',
        'changed_fields',
        'external_approval_reference',
    ];

    protected function casts(): array
    {
        return [
            'event_type' => MemberAdminEventType::class,
            'occurred_at' => 'datetime',
            'changed_fields' => 'array',
        ];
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
