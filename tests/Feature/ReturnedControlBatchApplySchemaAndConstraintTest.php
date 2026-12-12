<?php

namespace Tests\Feature;

use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlBatchApplyOutcome;
use App\Enums\ReturnedControlBatchApplyRunStatus;
use App\Enums\ReturnedControlBatchRowEligibility;
use App\Models\CogsCertificate;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\PrcLicenceVerification;
use App\Models\ReturnedControlBatch;
use App\Models\ReturnedControlBatchApplyItem;
use App\Models\ReturnedControlBatchApplyRun;
use App\Models\ReturnedControlBatchRow;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReturnedControlBatchApplySchemaAndConstraintTest extends TestCase
{
    use RefreshDatabase;

    public function test_apply_runs_and_items_persist_valid_records_and_enforce_postgresql_constraints(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $member = Member::factory()->create();
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $batch = ReturnedControlBatch::factory()->create([
            'staged_by_user_id' => $actor->id,
            'total_row_count' => 2,
            'ready_for_review_count' => 2,
            'held_count' => 0,
            'unsupported_count' => 0,
        ]);

        $rowOne = ReturnedControlBatchRow::factory()->create([
            'batch_id' => $batch->id,
            'row_sequence' => 1,
            'source_tab' => 'FY 2025-2026 Returns',
            'source_row_number' => 2,
            'control_number_literal' => 'PMA-CN-P6-SCHEMA-01',
            'control_number_normalized' => 'pma-cn-p6-schema-01',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'external_return_date' => '2026-07-14',
            'external_return_date_unknown' => false,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance,
            'matched_filing_ids' => [1],
            'review_eligibility' => ReturnedControlBatchRowEligibility::ReadyForReview,
            'conflict_reasons' => [],
        ]);

        $rowTwo = ReturnedControlBatchRow::factory()->create([
            'batch_id' => $batch->id,
            'row_sequence' => 2,
            'source_tab' => 'FY 2025-2026 Returns',
            'source_row_number' => 3,
            'control_number_literal' => 'PMA-CN-P6-SCHEMA-02',
            'control_number_normalized' => 'pma-cn-p6-schema-02',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'external_return_date' => '2026-07-14',
            'external_return_date_unknown' => false,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance,
            'matched_filing_ids' => [1],
            'review_eligibility' => ReturnedControlBatchRowEligibility::ReadyForReview,
            'conflict_reasons' => [],
        ]);

        $returnedControl = ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-CN-P6-SCHEMA-01',
            'control_number_normalized' => 'pma-cn-p6-schema-01',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'encoded_by_user_id' => $actor->id,
        ]);

        $prc = PrcLicenceVerification::factory()->create([
            'member_id' => $member->id,
            'verified_by_user_id' => $actor->id,
        ]);

        $certificate = CogsCertificate::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'returned_control_number_id' => $returnedControl->id,
            'control_number_literal' => 'PMA-CN-P6-SCHEMA-01',
            'control_number_normalized' => 'pma-cn-p6-schema-01',
            'prc_licence_verification_id' => $prc->id,
            'issued_by_user_id' => $actor->id,
        ]);

        $run = ReturnedControlBatchApplyRun::factory()->create([
            'batch_id' => $batch->id,
            'applied_by_user_id' => $actor->id,
            'status' => ReturnedControlBatchApplyRunStatus::Completed,
            'selected_row_ids' => [$rowOne->id, $rowTwo->id],
            'selected_row_count' => 2,
            'processed_row_count' => 2,
            'applied_count' => 1,
            'unchanged_count' => 0,
            'conflicted_count' => 1,
            'failed_count' => 0,
            'last_processed_row_id' => $rowTwo->id,
            'idempotency_key' => 'p6-schema-run-1',
        ]);

        $appliedItem = ReturnedControlBatchApplyItem::factory()->create([
            'apply_run_id' => $run->id,
            'batch_id' => $batch->id,
            'batch_row_id' => $rowOne->id,
            'outcome' => ReturnedControlBatchApplyOutcome::Applied,
            'reason_code' => 'issued',
            'outcome_message' => 'Issued COGS certificate.',
            'returned_control_number_id' => $returnedControl->id,
            'cogs_certificate_id' => $certificate->id,
        ]);

        $conflictedItem = ReturnedControlBatchApplyItem::factory()->conflicted()->create([
            'apply_run_id' => $run->id,
            'batch_id' => $batch->id,
            'batch_row_id' => $rowTwo->id,
            'reason_code' => 'member_fiscal_year_already_issued',
            'outcome_message' => 'Member already issued for this fiscal year.',
            'details' => ['conflicting_cogs_certificate_id' => $certificate->id],
        ]);

        $this->assertTrue($run->batch->is($batch));
        $this->assertTrue($run->appliedBy->is($actor));
        $this->assertCount(2, $run->items);
        $this->assertCount(1, $batch->applyRuns);
        $this->assertTrue($appliedItem->applyRun->is($run));
        $this->assertTrue($appliedItem->batchRow->is($rowOne));
        $this->assertTrue($appliedItem->returnedControlNumber->is($returnedControl));
        $this->assertTrue($appliedItem->cogsCertificate->is($certificate));
        $this->assertTrue($rowOne->latestApplyItem->is($appliedItem));
        $this->assertTrue($rowTwo->latestApplyItem->is($conflictedItem));

        $this->assertConstraintViolation(function () use ($batch, $actor, $rowOne): void {
            DB::table('returned_control_batch_apply_runs')->insert([
                'batch_id' => $batch->id,
                'applied_by_user_id' => $actor->id,
                'status' => 'completed',
                'selected_row_ids' => json_encode([$rowOne->id]),
                'selected_row_count' => 1,
                'processed_row_count' => 1,
                'applied_count' => 0,
                'unchanged_count' => 0,
                'conflicted_count' => 0,
                'failed_count' => 0,
                'started_at' => now(),
                'finished_at' => now(),
                'request_fingerprint' => str_repeat('a', 64),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertConstraintViolation(function () use ($batch, $actor, $rowOne): void {
            DB::table('returned_control_batch_apply_runs')->insert([
                'batch_id' => $batch->id,
                'applied_by_user_id' => $actor->id,
                'status' => 'completed',
                'selected_row_ids' => json_encode([$rowOne->id]),
                'selected_row_count' => 1,
                'processed_row_count' => 1,
                'applied_count' => 1,
                'unchanged_count' => 0,
                'conflicted_count' => 0,
                'failed_count' => 0,
                'started_at' => now(),
                'finished_at' => null,
                'request_fingerprint' => str_repeat('b', 64),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertConstraintViolation(function () use ($run, $batch, $rowTwo): void {
            DB::table('returned_control_batch_apply_items')->insert([
                'apply_run_id' => $run->id,
                'batch_id' => $batch->id,
                'batch_row_id' => $rowTwo->id,
                'outcome' => 'applied',
                'reason_code' => 'issued',
                'outcome_message' => 'Missing certificate link.',
                'returned_control_number_id' => null,
                'cogs_certificate_id' => null,
                'details' => '{}',
                'processed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertConstraintViolation(function () use ($run, $batch, $rowOne, $certificate): void {
            DB::table('returned_control_batch_apply_items')->insert([
                'apply_run_id' => $run->id,
                'batch_id' => $batch->id,
                'batch_row_id' => $rowOne->id,
                'outcome' => 'conflicted',
                'reason_code' => 'duplicate_in_run',
                'outcome_message' => 'Duplicate row in same run.',
                'returned_control_number_id' => null,
                'cogs_certificate_id' => $certificate->id,
                'details' => '{}',
                'processed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    private function assertConstraintViolation(callable $callback): void
    {
        try {
            DB::transaction($callback);
            $this->fail('Expected PostgreSQL constraint violation did not occur.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
