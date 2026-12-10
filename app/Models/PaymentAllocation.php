<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money\Money;
use Database\Factories\PaymentAllocationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property Money $allocated_amount
 */
class PaymentAllocation extends Model
{
    /** @use HasFactory<PaymentAllocationFactory> */
    use HasFactory;

    protected $fillable = [
        'confirmed_payment_id',
        'obligation_id',
        'allocated_amount',
    ];

    protected $casts = [
        'allocated_amount' => MoneyCast::class,
    ];

    /** @return BelongsTo<ConfirmedPayment, $this> */
    public function confirmedPayment(): BelongsTo
    {
        return $this->belongsTo(ConfirmedPayment::class, 'confirmed_payment_id');
    }

    /** @return BelongsTo<Obligation, $this> */
    public function obligation(): BelongsTo
    {
        return $this->belongsTo(Obligation::class, 'obligation_id');
    }
}
