<?php

namespace Database\Factories;

use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlBatchRowConflictReason;
use App\Enums\ReturnedControlBatchRowEligibility;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\ReturnedControlBatch;
use App\Models\ReturnedControlBatchRow;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReturnedControlBatchRow>
 */
class ReturnedControlBatchRowFactory extends Factory
{
    protected $model = ReturnedControlBatchRow::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $sequence = $this->faker->unique()->numberBetween(1, 90000);
        $literal = sprintf('PMA-SYN-BATCH-%05d', $sequence);

        return [
            'batch_id' => ReturnedControlBatch::factory(),
            'row_sequence' => $sequence,
            'source_tab' => 'FY 2025-2026 Returns',
            'source_row_number' => $sequence + 1,
            'row_kind' => 'control_return',
            'control_number_literal' => $literal,
            'control_number_normalized' => strtolower($literal),
            'is_compound_reference' => false,
            'is_multi_report_reference' => false,
            'return_source_reference' => null,
            'member_id' => Member::factory(),
            'reported_member_name' => 'Synthetic Member',
            'reported_pma_number' => 'PMA-SYN-1001',
            'fiscal_year_id' => FiscalYear::factory(),
            'reported_fiscal_period' => 'FY 2025-2026',
            'external_return_date' => '2026-07-14',
            'external_return_date_unknown' => false,
            'external_issuance_date' => null,
            'external_issuance_date_unknown' => true,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance,
            'matched_filing_ids' => [],
            'matched_request_ids' => [],
            'matched_request_link_ids' => [],
            'reported_filing_references' => [],
            'reported_request_references' => [],
            'no_remittance_reason' => null,
            'no_remittance_evidence_source' => null,
            'no_remittance_evidence_basis' => null,
            'no_remittance_confirmed' => false,
            'review_eligibility' => ReturnedControlBatchRowEligibility::ReadyForReview,
            'conflict_reasons' => [],
            'match_evidence' => [],
            'raw_row_payload' => [],
            'provenance_notes' => null,
        ];
    }

    public function held(): static
    {
        return $this->state(fn (): array => [
            'member_id' => null,
            'fiscal_year_id' => null,
            'external_return_date' => null,
            'external_return_date_unknown' => true,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::UnlinkedPendingEvidence,
            'review_eligibility' => ReturnedControlBatchRowEligibility::Held,
            'conflict_reasons' => [
                ReturnedControlBatchRowConflictReason::MissingReturnDate->value,
            ],
        ]);
    }

    public function unsupported(): static
    {
        return $this->state(fn (): array => [
            'row_kind' => 'summary',
            'control_number_literal' => null,
            'control_number_normalized' => null,
            'member_id' => null,
            'fiscal_year_id' => null,
            'external_return_date' => null,
            'external_return_date_unknown' => true,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::UnlinkedPendingEvidence,
            'review_eligibility' => ReturnedControlBatchRowEligibility::Unsupported,
            'conflict_reasons' => [
                ReturnedControlBatchRowConflictReason::UnsupportedRowShape->value,
            ],
        ]);
    }
}
