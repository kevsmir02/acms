<?php

namespace Database\Factories;

use App\Enums\PmaFilingEvidenceMode;
use App\Enums\PmaFilingKind;
use App\Models\PmaRemittanceFiling;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PmaRemittanceFiling>
 */
class PmaRemittanceFilingFactory extends Factory
{
    protected $model = PmaRemittanceFiling::class;

    public function definition(): array
    {
        $reference = 'PMA-SYN-'.fake()->unique()->numerify('2026-####');
        $custodyLocation = 'ACMS Secretariat Filing Cabinet';
        $externalRef = 'Binder 2026 Ref '.fake()->numerify('###');
        $attribution = 'Synthetic Treasurer Office';

        return [
            'evidence_mode' => PmaFilingEvidenceMode::ExternalReference,
            'filing_kind' => PmaFilingKind::Original,
            'amends_filing_id' => null,
            'adjustment_reason' => null,
            'adjustment_authority_reference' => null,
            'report_reference' => $reference,
            'remittance_date' => '2026-06-15',
            'remittance_date_unknown' => false,
            'filing_date' => '2026-06-18',
            'filing_date_unknown' => false,
            'artifact_disk' => null,
            'artifact_storage_key' => null,
            'artifact_original_filename' => null,
            'artifact_mime_type' => null,
            'artifact_size_bytes' => null,
            'artifact_sha256' => null,
            'external_custody_location' => $custodyLocation,
            'external_evidence_reference' => $externalRef,
            'external_reference_attribution' => $attribution,
            'provenance_notes' => null,
            'recorded_by_user_id' => User::factory(),
            'recorded_at' => CarbonImmutable::now('UTC'),
            'idempotency_key' => null,
            'evidence_fingerprint' => hash('sha256', Str::uuid()->toString()),
        ];
    }
}
