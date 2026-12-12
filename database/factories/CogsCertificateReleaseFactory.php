<?php

namespace Database\Factories;

use App\Enums\CogsCertificateReleaseStatus;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateRelease;
use App\Models\PrcLicenceVerification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CogsCertificateRelease>
 */
class CogsCertificateReleaseFactory extends Factory
{
    protected $model = CogsCertificateRelease::class;

    public function definition(): array
    {
        $now = CarbonImmutable::now('UTC');

        return [
            'cogs_certificate_id' => CogsCertificate::factory(),
            'release_status' => CogsCertificateReleaseStatus::Released,
            'released_by_user_id' => User::factory(),
            'released_at' => $now,
            'release_date_local' => $now->setTimezone('Asia/Manila')->toDateString(),
            'released_with_issuance' => false,
            'release_reason' => 'Verified and authorized for Member Portal delivery.',
            'release_authority_reference' => null,
            'prc_licence_verification_id' => PrcLicenceVerification::factory(),
            'release_eligibility_snapshot' => [
                'overall_status' => 'cleared',
            ],
            'idempotency_key' => null,
        ];
    }
}
