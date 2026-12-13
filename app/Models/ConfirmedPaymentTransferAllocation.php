<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property Money $allocated_amount
 */
class ConfirmedPaymentTransferAllocation extends Model
{
    protected $fillable = [
        'confirmed_payment_transfer_id',
        'obligation_id',
        'allocated_amount',
    ];

    protected $casts = [
        'allocated_amount' => MoneyCast::class,
    ];

    /** @return BelongsTo<ConfirmedPaymentTransfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(ConfirmedPaymentTransfer::class, 'confirmed_payment_transfer_id');
    }

    /** @return BelongsTo<Obligation, $this> */
    public function obligation(): BelongsTo
    {
        return $this->belongsTo(Obligation::class, 'obligation_id');
    }
}
