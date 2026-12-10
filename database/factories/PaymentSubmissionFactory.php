<?php

namespace Database\Factories;

use App\Enums\PaymentSubmissionStatus;
use App\Enums\PaymentSubmitterRole;
use App\Models\Member;
use App\Models\PaymentSubmission;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentSubmission>
 */
class PaymentSubmissionFactory extends Factory
{
    protected $model = PaymentSubmission::class;

    public function definition(): array
    {
        return [
            'member_id' => Member::factory(),
            'created_by_user_id' => User::factory(),
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'submitted_amount' => '2900.00',
            'transfer_date' => '2026-06-15',
            'status' => PaymentSubmissionStatus::AwaitingReview,
            'legacy_source_dataset' => null,
            'legacy_source_collection' => null,
            'legacy_source_record_ref' => null,
        ];
    }

    public function declined(): static
    {
        return $this->state(fn (): array => [
            'status' => PaymentSubmissionStatus::Declined,
        ]);
    }

    public function confirmed(): static
    {
        return $this->state(fn (): array => [
            'status' => PaymentSubmissionStatus::Confirmed,
        ]);
    }
}
