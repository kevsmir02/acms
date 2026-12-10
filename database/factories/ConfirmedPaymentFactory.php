<?php

namespace Database\Factories;

use App\Models\ConfirmedPayment;
use App\Models\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConfirmedPayment>
 */
class ConfirmedPaymentFactory extends Factory
{
    protected $model = ConfirmedPayment::class;

    public function definition(): array
    {
        return [
            'payment_submission_id' => null,
            'payment_review_attempt_id' => null,
            'member_id' => Member::factory(),
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => User::factory(),
            'approved_at' => CarbonImmutable::now('UTC'),
            'approval_date_unknown' => false,
            'legacy_source_dataset' => null,
            'legacy_source_collection' => null,
            'legacy_source_record_ref' => null,
        ];
    }

    public function approvalDateUnknown(): static
    {
        return $this->state(fn (): array => [
            'approved_at' => null,
            'approval_date_unknown' => true,
        ]);
    }
}
