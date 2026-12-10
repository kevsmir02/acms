<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\FeeScheduleComponentType;
use App\Support\Money\Money;
use Database\Factories\FeeScheduleComponentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property Money $amount
 */
class FeeScheduleComponent extends Model
{
    /** @use HasFactory<FeeScheduleComponentFactory> */
    use HasFactory;

    protected $fillable = [
        'fee_schedule_id',
        'component_type',
        'label',
        'amount',
        'is_exempt',
        'sort_order',
    ];

    protected $casts = [
        'component_type' => FeeScheduleComponentType::class,
        'amount' => MoneyCast::class,
        'is_exempt' => 'boolean',
        'sort_order' => 'integer',
    ];

    /** @return BelongsTo<FeeSchedule, $this> */
    public function feeSchedule(): BelongsTo
    {
        return $this->belongsTo(FeeSchedule::class, 'fee_schedule_id');
    }
}
