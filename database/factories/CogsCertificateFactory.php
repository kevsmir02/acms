<?php

namespace Database\Factories;

use App\Enums\CogsSpecimenMode;
use App\Models\CogsCertificate;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\PrcLicenceVerification;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CogsCertificate>
 */
class CogsCertificateFactory extends Factory
{
    protected $model = CogsCertificate::class;

    public function definition(): array
    {
        $controlLiteral = 'PMA-CN-'.strtoupper(Str::random(8));
        $now = CarbonImmutable::now('UTC');

        return [
            'member_id' => Member::factory(),
            'fiscal_year_id' => FiscalYear::factory(),
            'returned_control_number_id' => ReturnedControlNumber::factory(),
            'control_number_literal' => $controlLiteral,
            'control_number_normalized' => $controlLiteral,
            'prc_licence_verification_id' => PrcLicenceVerification::factory(),
            'specimen_mode' => CogsSpecimenMode::SyntheticSpecimen,
            'control_encoded_at' => $now->subHour(),
            'certificate_date' => $now->setTimezone('Asia/Manila')->toDateString(),
            'expires_on' => '2026-05-31',
            'issued_at' => $now,
            'issued_by_user_id' => User::factory(),
            'artifact_disk' => 'cogs_certificates',
            'artifact_storage_key' => 'committed/'.Str::uuid()->toString().'.pdf',
            'artifact_filename' => 'acms-cogs-specimen.pdf',
            'artifact_mime_type' => 'application/pdf',
            'artifact_size_bytes' => 1024,
            'artifact_sha256' => hash('sha256', $controlLiteral),
            'artifact_verified_at' => $now,
            'rendered_inputs_snapshot' => [
                'control_number_literal' => $controlLiteral,
                'specimen_banner' => 'SYNTHETIC SPECIMEN — NOT FOR OFFICIAL ISSUE (ART-03 / GATE-03)',
            ],
            'eligibility_basis_snapshot' => [
                'overall_status' => 'cleared',
            ],
            'idempotency_key' => null,
            'request_fingerprint' => hash('sha256', 'req-'.$controlLiteral),
            'version_number' => 1,
            'replaces_certificate_id' => null,
            'lineage_root_certificate_id' => null,
        ];
    }
}
