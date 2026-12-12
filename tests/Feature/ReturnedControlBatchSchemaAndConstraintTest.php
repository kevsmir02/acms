<?php

namespace Tests\Feature;

use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlBatchRowConflictReason;
use App\Enums\ReturnedControlBatchRowEligibility;
use App\Enums\ReturnedControlBatchSourceFormat;
use App\Enums\ReturnedControlBatchStatus;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\ReturnedControlBatch;
use App\Models\ReturnedControlBatchRow;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReturnedControlBatchSchemaAndConstraintTest extends TestCase
{
    use RefreshDatabase;

    public function test_returned_control_batch_and_rows_persist_valid_records_and_enforce_postgresql_constraints(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $member = Member::factory()->create();
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $batch = ReturnedControlBatch::factory()->create([
            'batch_label' => 'Synthetic Q3 Multi-Tab Return Batch',
            'source_format' => ReturnedControlBatchSourceFormat::Json,
            'batch_status' => ReturnedControlBatchStatus::Staged,
            'tab_count' => 2,
            'total_row_count' => 3,
            'ready_for_review_count' => 1,
            'held_count' => 1,
            'unsupported_count' => 1,
            'staged_by_user_id' => $actor->id,
        ]);

        $readyRow = ReturnedControlBatchRow::factory()->create([
            'batch_id' => $batch->id,
            'row_sequence' => 1,
            'source_tab' => 'FY 2025-2026 Returns',
            'source_row_number' => 2,
            'control_number_literal' => 'PMA-CN-BATCH-001',
            'control_number_normalized' => 'pma-cn-batch-001',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'external_return_date' => '2026-07-14',
            'external_return_date_unknown' => false,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance,
            'matched_filing_ids' => [101],
            'review_eligibility' => ReturnedControlBatchRowEligibility::ReadyForReview,
            'conflict_reasons' => [],
        ]);

        $heldRow = ReturnedControlBatchRow::factory()->held()->create([
            'batch_id' => $batch->id,
            'row_sequence' => 2,
            'source_tab' => 'Undated Returns',
            'source_row_number' => 3,
            'control_number_literal' => 'PMA-CN-BATCH-002',
            'control_number_normalized' => 'pma-cn-batch-002',
            'conflict_reasons' => [
                ReturnedControlBatchRowConflictReason::MissingReturnDate->value,
                ReturnedControlBatchRowConflictReason::MissingFiscalPeriod->value,
            ],
        ]);

        $unsupportedRow = ReturnedControlBatchRow::factory()->unsupported()->create([
            'batch_id' => $batch->id,
            'row_sequence' => 3,
            'source_tab' => 'Undated Returns',
            'source_row_number' => 4,
        ]);

        $this->assertTrue($batch->stagedBy->is($actor));
        $this->assertCount(3, $batch->rows);
        $this->assertTrue($readyRow->batch->is($batch));
        $this->assertTrue($readyRow->member->is($member));
        $this->assertTrue($readyRow->fiscalYear->is($fiscalYear));
        $this->assertSame(ReturnedControlBatchRowEligibility::ReadyForReview, $readyRow->review_eligibility);
        $this->assertSame(ReturnedControlBatchRowEligibility::Held, $heldRow->review_eligibility);
        $this->assertSame(ReturnedControlBatchRowEligibility::Unsupported, $unsupportedRow->review_eligibility);

        $this->assertConstraintViolation(function () use ($actor): void {
            DB::table('returned_control_batches')->insert([
                'batch_label' => 'Bad Count Batch',
                'return_source' => 'PMA National Export Batch',
                'source_format' => 'json',
                'source_sha256' => str_repeat('a', 64),
                'source_size_bytes' => 120,
                'batch_status' => 'staged',
                'tab_count' => 1,
                'total_row_count' => 5,
                'ready_for_review_count' => 1,
                'held_count' => 1,
                'unsupported_count' => 1,
                'multi_report_row_count' => 0,
                'repeated_control_row_count' => 0,
                'tab_summaries' => '[]',
                'period_summaries' => '[]',
                'staged_by_user_id' => $actor->id,
                'staged_at' => now(),
                'submission_fingerprint' => str_repeat('b', 64),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertConstraintViolation(function () use ($batch, $member, $fiscalYear): void {
            DB::table('returned_control_batch_rows')->insert([
                'batch_id' => $batch->id,
                'row_sequence' => 10,
                'source_tab' => 'Tab A',
                'source_row_number' => 2,
                'row_kind' => 'control_return',
                'control_number_literal' => 'PMA-CN-BAD-READY',
                'control_number_normalized' => 'pma-cn-bad-ready',
                'is_compound_reference' => false,
                'is_multi_report_reference' => false,
                'member_id' => $member->id,
                'fiscal_year_id' => $fiscalYear->id,
                'external_return_date' => null,
                'external_return_date_unknown' => true,
                'external_issuance_date' => null,
                'external_issuance_date_unknown' => true,
                'remittance_linkage_mode' => 'evidenced_remittance',
                'matched_filing_ids' => '[1]',
                'matched_request_ids' => '[]',
                'matched_request_link_ids' => '[]',
                'reported_filing_references' => '[]',
                'reported_request_references' => '[]',
                'no_remittance_confirmed' => false,
                'review_eligibility' => 'ready_for_review',
                'conflict_reasons' => '[]',
                'match_evidence' => '{}',
                'raw_row_payload' => '{}',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertConstraintViolation(function () use ($batch, $member): void {
            DB::table('returned_control_batch_rows')->insert([
                'batch_id' => $batch->id,
                'row_sequence' => 11,
                'source_tab' => 'Tab A',
                'source_row_number' => 3,
                'row_kind' => 'control_return',
                'control_number_literal' => 'PMA-CN-NO-FY',
                'control_number_normalized' => 'pma-cn-no-fy',
                'is_compound_reference' => false,
                'is_multi_report_reference' => false,
                'member_id' => $member->id,
                'fiscal_year_id' => null,
                'external_return_date' => '2026-07-14',
                'external_return_date_unknown' => false,
                'external_issuance_date' => null,
                'external_issuance_date_unknown' => true,
                'remittance_linkage_mode' => 'evidenced_remittance',
                'matched_filing_ids' => '[1]',
                'matched_request_ids' => '[]',
                'matched_request_link_ids' => '[]',
                'reported_filing_references' => '[]',
                'reported_request_references' => '[]',
                'no_remittance_confirmed' => false,
                'review_eligibility' => 'ready_for_review',
                'conflict_reasons' => '[]',
                'match_evidence' => '{}',
                'raw_row_payload' => '{}',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertConstraintViolation(function () use ($batch, $member, $fiscalYear): void {
            DB::table('returned_control_batch_rows')->insert([
                'batch_id' => $batch->id,
                'row_sequence' => 12,
                'source_tab' => 'FY 2025-2026 Returns',
                'source_row_number' => 2,
                'row_kind' => 'control_return',
                'control_number_literal' => 'PMA-CN-DUP-COORD',
                'control_number_normalized' => 'pma-cn-dup-coord',
                'is_compound_reference' => false,
                'is_multi_report_reference' => false,
                'member_id' => $member->id,
                'fiscal_year_id' => $fiscalYear->id,
                'external_return_date' => '2026-07-14',
                'external_return_date_unknown' => false,
                'external_issuance_date' => null,
                'external_issuance_date_unknown' => true,
                'remittance_linkage_mode' => 'evidenced_remittance',
                'matched_filing_ids' => '[1]',
                'matched_request_ids' => '[]',
                'matched_request_link_ids' => '[]',
                'reported_filing_references' => '[]',
                'reported_request_references' => '[]',
                'no_remittance_confirmed' => false,
                'review_eligibility' => 'ready_for_review',
                'conflict_reasons' => '[]',
                'match_evidence' => '{}',
                'raw_row_payload' => '{}',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertConstraintViolation(function () use ($batch): void {
            DB::table('returned_control_batch_rows')->insert([
                'batch_id' => $batch->id,
                'row_sequence' => 13,
                'source_tab' => 'Tab B',
                'source_row_number' => 5,
                'row_kind' => 'control_return',
                'control_number_literal' => 'PMA-CN-HELD-EMPTY',
                'control_number_normalized' => 'pma-cn-held-empty',
                'is_compound_reference' => false,
                'is_multi_report_reference' => false,
                'member_id' => null,
                'fiscal_year_id' => null,
                'external_return_date' => null,
                'external_return_date_unknown' => true,
                'external_issuance_date' => null,
                'external_issuance_date_unknown' => true,
                'remittance_linkage_mode' => 'unlinked_pending_evidence',
                'matched_filing_ids' => '[]',
                'matched_request_ids' => '[]',
                'matched_request_link_ids' => '[]',
                'reported_filing_references' => '[]',
                'reported_request_references' => '[]',
                'no_remittance_confirmed' => false,
                'review_eligibility' => 'held',
                'conflict_reasons' => '[]',
                'match_evidence' => '{}',
                'raw_row_payload' => '{}',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    private function assertConstraintViolation(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Expected PostgreSQL constraint violation was not thrown.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
