<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberProfileEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'actor_user_id',
        'member_id',
        'occurred_at',
        'changed_fields',
    ];

    protected function casts(): array
    {
        return [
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
