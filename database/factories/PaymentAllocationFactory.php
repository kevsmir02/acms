<?php

namespace Database\Factories;

use App\Models\ConfirmedPayment;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentAllocation>
 */
class PaymentAllocationFactory extends Factory
{
    protected $model = PaymentAllocation::class;

    public function definition(): array
    {
        return [
            'confirmed_payment_id' => ConfirmedPayment::factory(),
            'obligation_id' => Obligation::factory(),
            'allocated_amount' => '2900.00',
        ];
    }
}
