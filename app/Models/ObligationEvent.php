<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\ObligationEventType;
use App\Enums\ObligationStatus;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property ObligationEventType $event_type
 * @property CarbonImmutable $occurred_at
 * @property Money $before_amount_owed
 * @property Money $after_amount_owed
 * @property list<array{componentType: string, label: string, amount: string, isExempt: bool, sortOrder: int}>|null $before_component_breakdown
 * @property list<array{componentType: string, label: string, amount: string, isExempt: bool, sortOrder: int}>|null $after_component_breakdown
 * @property array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null $before_exemption_basis
 * @property array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null $after_exemption_basis
 * @property ObligationStatus $before_status
 * @property ObligationStatus $after_status
 */
class ObligationEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'obligation_id',
        'actor_user_id',
        'event_type',
        'occurred_at',
        'before_amount_owed',
        'after_amount_owed',
        'before_component_breakdown',
        'after_component_breakdown',
        'before_exemption_basis',
        'after_exemption_basis',
        'before_status',
        'after_status',
        'reason',
        'external_approval_reference',
    ];

    protected $casts = [
        'event_type' => ObligationEventType::class,
        'occurred_at' => 'immutable_datetime',
        'before_amount_owed' => MoneyCast::class,
        'after_amount_owed' => MoneyCast::class,
        'before_component_breakdown' => 'array',
        'after_component_breakdown' => 'array',
        'before_exemption_basis' => 'array',
        'after_exemption_basis' => 'array',
        'before_status' => ObligationStatus::class,
        'after_status' => ObligationStatus::class,
    ];

    /** @return BelongsTo<Obligation, $this> */
    public function obligation(): BelongsTo
    {
        return $this->belongsTo(Obligation::class, 'obligation_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
