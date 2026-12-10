<?php

namespace Tests\Feature;

use App\Enums\ObligationStatus;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ConfirmedPaymentSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_postgresql_schema_uses_numeric_12_2_for_confirmed_payment_and_allocation_amounts(): void
    {
        $confirmedColumns = DB::select(<<<'SQL'
            SELECT column_name, data_type, numeric_precision, numeric_scale
            FROM information_schema.columns
            WHERE table_schema = 'public'
              AND table_name = 'confirmed_payments'
              AND column_name = 'confirmed_amount'
        SQL);

        $this->assertCount(1, $confirmedColumns);
        $this->assertSame('numeric', $confirmedColumns[0]->data_type);
        $this->assertSame(12, (int) $confirmedColumns[0]->numeric_precision);
        $this->assertSame(2, (int) $confirmedColumns[0]->numeric_scale);

        $allocationColumns = DB::select(<<<'SQL'
            SELECT column_name, data_type, numeric_precision, numeric_scale
            FROM information_schema.columns
            WHERE table_schema = 'public'
              AND table_name = 'payment_allocations'
              AND column_name = 'allocated_amount'
        SQL);

        $this->assertCount(1, $allocationColumns);
        $this->assertSame('numeric', $allocationColumns[0]->data_type);
        $this->assertSame(12, (int) $allocationColumns[0]->numeric_precision);
        $this->assertSame(2, (int) $allocationColumns[0]->numeric_scale);
    }

    public function test_database_enforces_nullable_safe_uniqueness_on_confirmed_payments(): void
    {
        $member = Member::factory()->create();
        $verifier = User::factory()->create(['member_id' => null]);
        $now = now()->utc();

        $historicalOneId = DB::table('confirmed_payments')->insertGetId([
            'payment_submission_id' => null,
            'payment_review_attempt_id' => null,
            'member_id' => $member->id,
            'confirmed_amount' => '1500.00',
            'approved_by_user_id' => null,
            'approved_at' => null,
            'approval_date_unknown' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $historicalTwoId = DB::table('confirmed_payments')->insertGetId([
            'payment_submission_id' => null,
            'payment_review_attempt_id' => null,
            'member_id' => $member->id,
            'confirmed_amount' => '2000.00',
            'approved_by_user_id' => null,
            'approved_at' => null,
            'approval_date_unknown' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertGreaterThan($historicalOneId, $historicalTwoId);

        $submissionA = PaymentSubmission::factory()->create(['member_id' => $member->id]);
        $attemptA = PaymentReviewAttempt::factory()->create(['payment_submission_id' => $submissionA->id]);
        $submissionB = PaymentSubmission::factory()->create(['member_id' => $member->id]);
        $attemptB = PaymentReviewAttempt::factory()->create(['payment_submission_id' => $submissionB->id]);

        DB::table('confirmed_payments')->insert([
            'payment_submission_id' => $submissionA->id,
            'payment_review_attempt_id' => $attemptA->id,
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => $now,
            'approval_date_unknown' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertInsertFailsWithSqlState('confirmed_payments', [
            'payment_submission_id' => $submissionA->id,
            'payment_review_attempt_id' => $attemptB->id,
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => $now,
            'approval_date_unknown' => false,
        ], '23505');

        $this->assertInsertFailsWithSqlState('confirmed_payments', [
            'payment_submission_id' => $submissionB->id,
            'payment_review_attempt_id' => $attemptA->id,
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => $now,
            'approval_date_unknown' => false,
        ], '23505');
    }

    public function test_database_enforces_approval_date_exclusivity_positive_amounts_and_unique_obligation_allocations(): void
    {
        $member = Member::factory()->create();
        $verifier = User::factory()->create(['member_id' => null]);
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'status' => ObligationStatus::Active,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
        ]);

        $now = now()->utc();

        $this->assertInsertFailsWithSqlState('confirmed_payments', [
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => $now,
            'approval_date_unknown' => true,
        ], '23514');

        $this->assertInsertFailsWithSqlState('confirmed_payments', [
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => null,
            'approval_date_unknown' => false,
        ], '23514');

        $this->assertInsertFailsWithSqlState('confirmed_payments', [
            'member_id' => $member->id,
            'confirmed_amount' => '0.00',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => $now,
            'approval_date_unknown' => false,
        ], '23514');

        $this->assertInsertFailsWithSqlState('confirmed_payments', [
            'member_id' => $member->id,
            'confirmed_amount' => '-100.00',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => $now,
            'approval_date_unknown' => false,
        ], '23514');

        $this->assertInsertFailsWithSqlState('confirmed_payments', [
            'member_id' => $member->id,
            'confirmed_amount' => '100.00',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => $now,
            'approval_date_unknown' => false,
            'legacy_source_dataset' => 'only-dataset',
            'legacy_source_collection' => null,
            'legacy_source_record_ref' => null,
        ], '23514');

        $confirmedOneId = DB::table('confirmed_payments')->insertGetId([
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => $now,
            'approval_date_unknown' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $confirmedTwoId = DB::table('confirmed_payments')->insertGetId([
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => $now,
            'approval_date_unknown' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertInsertFailsWithSqlState('payment_allocations', [
            'confirmed_payment_id' => $confirmedOneId,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '0.00',
        ], '23514');

        $this->assertInsertFailsWithSqlState('payment_allocations', [
            'confirmed_payment_id' => $confirmedOneId,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '-10.00',
        ], '23514');

        DB::table('payment_allocations')->insert([
            'confirmed_payment_id' => $confirmedOneId,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '2900.00',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertInsertFailsWithSqlState('payment_allocations', [
            'confirmed_payment_id' => $confirmedTwoId,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '2900.00',
        ], '23505');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertInsertFailsWithSqlState(string $table, array $data, string $expectedSqlState): void
    {
        try {
            DB::transaction(static function () use ($table, $data): void {
                DB::table($table)->insert(array_merge($data, [
                    'created_at' => now()->utc(),
                    'updated_at' => now()->utc(),
                ]));
            });

            $this->fail(sprintf('Expected SQLSTATE %s for invalid insert into %s.', $expectedSqlState, $table));
        } catch (QueryException $exception) {
            $this->assertSame($expectedSqlState, $exception->getCode());
        }
    }
}
