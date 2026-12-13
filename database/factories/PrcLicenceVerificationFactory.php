<?php

namespace Database\Factories;

use App\Enums\PrcLicenceVerificationStatus;
use App\Models\Member;
use App\Models\PrcLicenceVerification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PrcLicenceVerification>
 */
class PrcLicenceVerificationFactory extends Factory
{
    protected $model = PrcLicenceVerification::class;

    public function definition(): array
    {
        return [
            'member_id' => Member::factory(),
            'verification_status' => PrcLicenceVerificationStatus::Verified,
            'verified_prc_number' => $this->faker->numerify('009####'),
            'verified_expiry_date' => '2028-06-30',
            'evidence_source' => 'PRC LERIS Online Verification',
            'external_evidence_reference' => 'LERIS-SYN-'.$this->faker->unique()->numerify('#####'),
            'verification_notes' => null,
            'verified_by_user_id' => User::factory(),
            'verified_at' => CarbonImmutable::now('UTC'),
            'idempotency_key' => null,
        ];
    }

    public function requiresReview(): static
    {
        return $this->state(fn (): array => [
            'verification_status' => PrcLicenceVerificationStatus::RequiresReview,
            'verified_expiry_date' => null,
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (): array => [
            'verification_status' => PrcLicenceVerificationStatus::Rejected,
            'verified_expiry_date' => null,
        ]);
    }
}
