<?php

namespace Database\Factories;

use App\Enums\CogsCertificateDispositionReasonCategory;
use App\Enums\CogsCertificateDispositionType;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateDisposition;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CogsCertificateDisposition>
 */
class CogsCertificateDispositionFactory extends Factory
{
    protected $model = CogsCertificateDisposition::class;

    public function definition(): array
    {
        $now = CarbonImmutable::now('UTC');
        $token = Str::uuid()->toString();

        return [
            'cogs_certificate_id' => CogsCertificate::factory(),
            'disposition_type' => CogsCertificateDispositionType::Withdrawn,
            'replacement_certificate_id' => null,
            'reason_category' => CogsCertificateDispositionReasonCategory::ErroneousIssuance,
            'disposition_reason' => 'Evidenced synthetic withdrawal for test verification.',
            'authority_reference' => 'SYN-WD-AUTH-'.strtoupper(Str::random(6)),
            'evidence_summary' => 'Documented synthetic issuer authorization memo.',
            'recorded_by_user_id' => User::factory(),
            'recorded_at' => $now,
            'original_artifact_sha256' => hash('sha256', 'orig-'.$token),
            'idempotency_key' => null,
            'request_fingerprint' => hash('sha256', 'disp-'.$token),
        ];
    }
}
