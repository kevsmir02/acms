<?php

namespace Database\Factories;

use App\Enums\PmaNoRemittanceReason;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlHoldReason;
use App\Enums\ReturnedControlStagingStatus;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\PmaRemittanceFiling;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReturnedControlNumber>
 */
class ReturnedControlNumberFactory extends Factory
{
    protected $model = ReturnedControlNumber::class;

    public function definition(): array
    {
        $sequence = $this->faker->unique()->numberBetween(10000, 99999);
        $literal = sprintf('PMA-CN-2026-%05d', $sequence);

        return [
            'control_number_literal' => $literal,
            'control_number_normalized' => mb_strtolower($literal, 'UTF-8'),
            'is_compound_reference' => false,
            'return_source' => 'PMA National COGS Control Return Email Batch #'.$this->faker->numberBetween(1, 99),
            'return_source_reference' => 'Secretariat COGS Return Logbook Page '.$this->faker->numberBetween(1, 50),
            'member_id' => Member::factory(),
            'reported_member_name' => null,
            'reported_pma_number' => null,
            'fiscal_year_id' => FiscalYear::factory(),
            'reported_fiscal_period' => 'FY 2025-2026',
            'external_return_date' => '2026-07-12',
            'external_return_date_unknown' => false,
            'external_issuance_date' => '2026-07-10',
            'external_issuance_date_unknown' => false,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance,
            'pma_remittance_filing_id' => PmaRemittanceFiling::factory(),
            'cogs_control_number_request_id' => null,
            'cogs_control_number_request_link_id' => null,
            'no_remittance_reason' => null,
            'no_remittance_evidence_source' => null,
            'no_remittance_evidence_basis' => null,
            'no_remittance_confirmed' => false,
            'staging_status' => ReturnedControlStagingStatus::StagedForReview,
            'hold_reasons' => [],
            'match_diagnostics' => [],
            'provenance_notes' => null,
            'encoded_by_user_id' => User::factory(),
            'encoded_at' => CarbonImmutable::now('UTC'),
            'idempotency_key' => null,
            'submission_fingerprint' => hash('sha256', 'synthetic-returned-control-'.$sequence.'-'.$this->faker->uuid()),
        ];
    }

    public function evidencedNoRemittance(): static
    {
        return $this->state(fn (): array => [
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedNoRemittance,
            'pma_remittance_filing_id' => null,
            'cogs_control_number_request_id' => null,
            'cogs_control_number_request_link_id' => null,
            'no_remittance_reason' => PmaNoRemittanceReason::ExemptMembershipClassification,
            'no_remittance_evidence_source' => 'ACMS Secretariat Life Member Exemption Register',
            'no_remittance_evidence_basis' => 'Member holds Life Member classification exempt from annual PMA dues remittance.',
            'no_remittance_confirmed' => true,
        ]);
    }

    /**
     * @param  list<string>  $reasons
     */
    public function held(array $reasons = [ReturnedControlHoldReason::MissingFiscalPeriod->value]): static
    {
        return $this->state(fn (): array => [
            'staging_status' => ReturnedControlStagingStatus::Held,
            'hold_reasons' => $reasons,
        ]);
    }
}
