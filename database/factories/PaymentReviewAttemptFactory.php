<?php

namespace Database\Factories;

use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmitterRole;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PaymentReviewAttempt>
 */
class PaymentReviewAttemptFactory extends Factory
{
    protected $model = PaymentReviewAttempt::class;

    public function definition(): array
    {
        return [
            'payment_submission_id' => PaymentSubmission::factory(),
            'attempt_number' => 1,
            'previous_attempt_id' => null,
            'is_current' => true,
            'submitted_by_user_id' => User::factory(),
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'submitted_amount' => '2900.00',
            'transfer_date' => '2026-06-15',
            'claimed_obligations_snapshot' => [
                [
                    'obligationId' => '1',
                    'title' => 'Regular Annual Dues',
                    'obligationKind' => 'annual_dues',
                    'fiscalYearLabel' => 'FY 2025-2026',
                    'coveredPeriodLabel' => null,
                    'amountOwed' => '2900.00',
                ],
            ],
            'submitted_at' => CarbonImmutable::now('UTC'),
            'submitted_date_unknown' => false,
            'proof_disk' => 'payment_proofs',
            'proof_storage_key' => Str::uuid()->toString().'.pdf',
            'proof_mime_type' => 'application/pdf',
            'proof_size_bytes' => 1024,
            'proof_sha256' => hash('sha256', Str::uuid()->toString()),
            'proof_file_missing' => false,
            'decision' => PaymentReviewDecision::Pending,
            'decided_by_user_id' => null,
            'decided_at' => null,
            'decline_reason' => null,
            'decision_notes' => null,
        ];
    }

    public function declined(
        PaymentDeclineReason $reason = PaymentDeclineReason::UnreadableOrWrongProof,
        ?string $notes = 'Please upload a clearer copy of the deposit slip.',
    ): static {
        return $this->state(fn (): array => [
            'decision' => PaymentReviewDecision::Declined,
            'decided_at' => CarbonImmutable::now('UTC'),
            'decline_reason' => $reason,
            'decision_notes' => $notes,
        ]);
    }

    public function approved(): static
    {
        return $this->state(fn (): array => [
            'decision' => PaymentReviewDecision::Approved,
            'decided_at' => CarbonImmutable::now('UTC'),
            'decline_reason' => null,
        ]);
    }
}
