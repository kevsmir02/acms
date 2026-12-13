<?php

namespace Database\Factories;

use App\Enums\PmaRemittanceCoverageRole;
use App\Enums\PmaRemittanceCoverageStatus;
use App\Models\ConfirmedPayment;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PmaRemittanceFiling;
use App\Models\PmaRemittanceFilingCoverage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PmaRemittanceFilingCoverage>
 */
class PmaRemittanceFilingCoverageFactory extends Factory
{
    protected $model = PmaRemittanceFilingCoverage::class;

    public function definition(): array
    {
        return [
            'pma_remittance_filing_id' => PmaRemittanceFiling::factory(),
            'member_id' => Member::factory(),
            'obligation_id' => Obligation::factory(),
            'fiscal_year_id' => null,
            'covered_period_label' => 'FY 2025-2026',
            'confirmed_payment_id' => ConfirmedPayment::factory(),
            'coverage_role' => PmaRemittanceCoverageRole::InitialCoverage,
            'adjusts_coverage_id' => null,
            'reported_line_reference' => 'Line '.fake()->numberBetween(1, 50),
            'reported_remittance_amount' => '1500.00',
            'expected_pma_dues_amount' => '1500.00',
            'settled_obligation_amount' => '2900.00',
            'post_cutoff_consolidated_transfers' => false,
            'member_classification_snapshot' => 'Regular Member',
            'reconciliation_status' => PmaRemittanceCoverageStatus::Reconciled,
            'hold_reason' => null,
            'hold_details' => null,
            'coverage_notes' => null,
            'recorded_by_user_id' => User::factory(),
            'recorded_at' => CarbonImmutable::now('UTC'),
            'idempotency_key' => null,
            'coverage_fingerprint' => hash('sha256', Str::uuid()->toString()),
        ];
    }
}
