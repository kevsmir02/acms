<?php

namespace Database\Factories;

use App\Enums\ObligationKind;
use App\Enums\ObligationProvenanceSource;
use App\Enums\ObligationStatus;
use App\Models\BalanceDefinition;
use App\Models\Member;
use App\Models\Obligation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Obligation>
 */
class ObligationFactory extends Factory
{
    protected $model = Obligation::class;

    public function definition(): array
    {
        $components = [
            ['componentType' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'isExempt' => false, 'sortOrder' => 0],
            ['componentType' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '900.00', 'isExempt' => false, 'sortOrder' => 1],
            ['componentType' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'isExempt' => false, 'sortOrder' => 2],
        ];

        return [
            'member_id' => Member::factory(),
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => null,
            'fee_schedule_id' => null,
            'balance_definition_id' => null,
            'assigned_by_user_id' => null,
            'original_amount_owed' => '2900.00',
            'original_component_breakdown' => $components,
            'original_exemption_basis' => null,
            'original_schedule_snapshot' => null,
            'original_member_classification_snapshot' => null,
            'amount_owed' => '2900.00',
            'component_breakdown' => $components,
            'exemption_basis' => null,
            'status' => ObligationStatus::Active,
            'voided_at' => null,
            'needs_review' => false,
            'review_flagged_at' => null,
            'review_flag_reason' => null,
            'assigned_at' => now()->utc(),
            'assigned_date_unknown' => false,
            'covered_period_label' => null,
            'provenance_source' => null,
            'provenance_notes' => null,
            'legacy_source_dataset' => null,
            'legacy_source_collection' => null,
            'legacy_source_record_ref' => null,
        ];
    }

    public function historicalBalance(?BalanceDefinition $definition = null): static
    {
        return $this->state(fn (): array => [
            'obligation_kind' => ObligationKind::HistoricalBalance,
            'fiscal_year_id' => null,
            'fee_schedule_id' => null,
            'balance_definition_id' => $definition !== null ? $definition->id : BalanceDefinition::factory(),
            'original_amount_owed' => '1250.50',
            'original_component_breakdown' => null,
            'original_exemption_basis' => null,
            'original_schedule_snapshot' => null,
            'amount_owed' => '1250.50',
            'component_breakdown' => null,
            'exemption_basis' => null,
            'covered_period_label' => 'Pre-2024 Paper Ledger',
            'provenance_source' => ObligationProvenanceSource::PaperRecord,
            'provenance_notes' => 'Transcribed from bound ledger.',
        ]);
    }
}
