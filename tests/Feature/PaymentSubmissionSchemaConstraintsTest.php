<?php

namespace Tests\Feature;

use App\Enums\ObligationStatus;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PaymentSubmissionSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_postgresql_schema_uses_numeric_12_2_for_payment_submission_and_attempt_amounts(): void
    {
        $submissionColumns = DB::select(<<<'SQL'
            SELECT column_name, data_type, numeric_precision, numeric_scale
            FROM information_schema.columns
            WHERE table_schema = 'public'
              AND table_name = 'payment_submissions'
              AND column_name = 'submitted_amount'
        SQL);

        $this->assertCount(1, $submissionColumns);
        $this->assertSame('numeric', $submissionColumns[0]->data_type);
        $this->assertSame(12, (int) $submissionColumns[0]->numeric_precision);
        $this->assertSame(2, (int) $submissionColumns[0]->numeric_scale);

        $attemptColumns = DB::select(<<<'SQL'
            SELECT column_name, data_type, numeric_precision, numeric_scale
            FROM information_schema.columns
            WHERE table_schema = 'public'
              AND table_name = 'payment_review_attempts'
              AND column_name = 'submitted_amount'
        SQL);

        $this->assertCount(1, $attemptColumns);
        $this->assertSame('numeric', $attemptColumns[0]->data_type);
        $this->assertSame(12, (int) $attemptColumns[0]->numeric_precision);
        $this->assertSame(2, (int) $attemptColumns[0]->numeric_scale);
    }

    public function test_database_enforces_single_current_attempt_per_submission_and_unique_submission_obligations(): void
    {
        $member = Member::factory()->create();
        $user = User::factory()->forMember($member)->create();
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'status' => ObligationStatus::Active,
        ]);

        $now = now()->utc();
        $submissionId = DB::table('payment_submissions')->insertGetId([
            'member_id' => $member->id,
            'created_by_user_id' => $user->id,
            'submitted_by_role' => 'member',
            'submitted_amount' => '2900.00',
            'transfer_date' => '2026-06-15',
            'status' => 'awaiting_review',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('payment_submission_obligations')->insert([
            'payment_submission_id' => $submissionId,
            'obligation_id' => $obligation->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertInsertFailsWithSqlState('payment_submission_obligations', [
            'payment_submission_id' => $submissionId,
            'obligation_id' => $obligation->id,
        ], '23505');

        $snapshot = json_encode([[
            'obligationId' => (string) $obligation->id,
            'title' => 'Regular Annual Dues',
            'obligationKind' => 'annual_dues',
            'fiscalYearLabel' => 'FY 2025-2026',
            'coveredPeriodLabel' => null,
            'amountOwed' => '2900.00',
        ]], JSON_THROW_ON_ERROR);

        $firstAttemptId = DB::table('payment_review_attempts')->insertGetId([
            'payment_submission_id' => $submissionId,
            'attempt_number' => 1,
            'previous_attempt_id' => null,
            'is_current' => true,
            'submitted_by_user_id' => $user->id,
            'submitted_by_role' => 'member',
            'submitted_amount' => '2900.00',
            'transfer_date' => '2026-06-15',
            'claimed_obligations_snapshot' => $snapshot,
            'submitted_at' => $now,
            'submitted_date_unknown' => false,
            'proof_disk' => 'payment_proofs',
            'proof_storage_key' => '11111111-1111-4111-8111-111111111111.pdf',
            'proof_mime_type' => 'application/pdf',
            'proof_size_bytes' => 1024,
            'proof_sha256' => str_repeat('a', 64),
            'proof_file_missing' => false,
            'decision' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertInsertFailsWithSqlState('payment_review_attempts', [
            'payment_submission_id' => $submissionId,
            'attempt_number' => 2,
            'previous_attempt_id' => $firstAttemptId,
            'is_current' => true,
            'submitted_by_user_id' => $user->id,
            'submitted_by_role' => 'member',
            'submitted_amount' => '2900.00',
            'transfer_date' => '2026-06-16',
            'claimed_obligations_snapshot' => $snapshot,
            'submitted_at' => $now,
            'submitted_date_unknown' => false,
            'proof_disk' => 'payment_proofs',
            'proof_storage_key' => '22222222-2222-4222-8222-222222222222.pdf',
            'proof_mime_type' => 'application/pdf',
            'proof_size_bytes' => 2048,
            'proof_sha256' => str_repeat('b', 64),
            'proof_file_missing' => false,
            'decision' => 'pending',
        ], '23505');

        DB::table('payment_review_attempts')
            ->where('id', $firstAttemptId)
            ->update([
                'is_current' => false,
                'decision' => 'declined',
                'decline_reason' => 'unreadable_or_wrong_proof',
                'decided_at' => $now,
            ]);

        $secondAttemptId = DB::table('payment_review_attempts')->insertGetId([
            'payment_submission_id' => $submissionId,
            'attempt_number' => 2,
            'previous_attempt_id' => $firstAttemptId,
            'is_current' => true,
            'submitted_by_user_id' => $user->id,
            'submitted_by_role' => 'member',
            'submitted_amount' => '2900.00',
            'transfer_date' => '2026-06-16',
            'claimed_obligations_snapshot' => $snapshot,
            'submitted_at' => $now,
            'submitted_date_unknown' => false,
            'proof_disk' => 'payment_proofs',
            'proof_storage_key' => '33333333-3333-4333-8333-333333333333.pdf',
            'proof_mime_type' => 'application/pdf',
            'proof_size_bytes' => 2048,
            'proof_sha256' => str_repeat('c', 64),
            'proof_file_missing' => false,
            'decision' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertGreaterThan($firstAttemptId, $secondAttemptId);
    }

    public function test_database_enforces_submitted_at_unknown_exclusivity_and_check_constraints(): void
    {
        $member = Member::factory()->create();
        $user = User::factory()->forMember($member)->create();
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'status' => ObligationStatus::Active,
        ]);

        $now = now()->utc();
        $submissionId = DB::table('payment_submissions')->insertGetId([
            'member_id' => $member->id,
            'created_by_user_id' => $user->id,
            'submitted_by_role' => 'member',
            'submitted_amount' => '1500.00',
            'transfer_date' => null,
            'status' => 'awaiting_review',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $snapshot = json_encode([[
            'obligationId' => (string) $obligation->id,
            'title' => 'Historical Balance',
            'obligationKind' => 'historical_balance',
            'fiscalYearLabel' => null,
            'coveredPeriodLabel' => 'Pre-2024',
            'amountOwed' => '1500.00',
        ]], JSON_THROW_ON_ERROR);

        $validUnknownDateAttemptId = DB::table('payment_review_attempts')->insertGetId([
            'payment_submission_id' => $submissionId,
            'attempt_number' => 1,
            'previous_attempt_id' => null,
            'is_current' => false,
            'submitted_by_user_id' => null,
            'submitted_by_role' => 'member',
            'submitted_amount' => '1500.00',
            'transfer_date' => null,
            'claimed_obligations_snapshot' => $snapshot,
            'submitted_at' => null,
            'submitted_date_unknown' => true,
            'proof_disk' => null,
            'proof_storage_key' => null,
            'proof_mime_type' => null,
            'proof_size_bytes' => null,
            'proof_sha256' => null,
            'proof_file_missing' => true,
            'decision' => 'declined',
            'decline_reason' => 'unreadable_or_wrong_proof',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertGreaterThan(0, $validUnknownDateAttemptId);

        $baseAttempt = [
            'payment_submission_id' => $submissionId,
            'attempt_number' => 2,
            'previous_attempt_id' => $validUnknownDateAttemptId,
            'is_current' => true,
            'submitted_by_user_id' => $user->id,
            'submitted_by_role' => 'member',
            'submitted_amount' => '1500.00',
            'transfer_date' => null,
            'claimed_obligations_snapshot' => $snapshot,
            'submitted_at' => $now,
            'submitted_date_unknown' => false,
            'proof_disk' => 'payment_proofs',
            'proof_storage_key' => '44444444-4444-4444-8444-444444444444.png',
            'proof_mime_type' => 'image/png',
            'proof_size_bytes' => 512,
            'proof_sha256' => str_repeat('d', 64),
            'proof_file_missing' => false,
            'decision' => 'pending',
        ];

        $invalidAttempts = [
            array_merge($baseAttempt, ['submitted_at' => $now, 'submitted_date_unknown' => true]),
            array_merge($baseAttempt, ['submitted_at' => null, 'submitted_date_unknown' => false]),
            array_merge($baseAttempt, ['submitted_amount' => '0.00']),
            array_merge($baseAttempt, ['submitted_amount' => '-50.00']),
            array_merge($baseAttempt, ['claimed_obligations_snapshot' => '[]']),
            array_merge($baseAttempt, ['proof_file_missing' => false, 'proof_storage_key' => null]),
            array_merge($baseAttempt, ['decision' => 'declined', 'decline_reason' => null]),
            array_merge($baseAttempt, ['decision' => 'pending', 'decline_reason' => 'insufficient_amount']),
        ];

        foreach ($invalidAttempts as $attemptData) {
            $this->assertInsertFailsWithSqlState('payment_review_attempts', $attemptData, '23514');
        }

        $this->assertInsertFailsWithSqlState('payment_submissions', [
            'member_id' => $member->id,
            'created_by_user_id' => $user->id,
            'submitted_by_role' => 'member',
            'submitted_amount' => '0.00',
            'status' => 'awaiting_review',
        ], '23514');

        $this->assertInsertFailsWithSqlState('payment_submissions', [
            'member_id' => $member->id,
            'created_by_user_id' => $user->id,
            'submitted_by_role' => 'member',
            'submitted_amount' => '100.00',
            'status' => 'awaiting_review',
            'legacy_source_dataset' => 'only-dataset',
            'legacy_source_collection' => null,
            'legacy_source_record_ref' => null,
        ], '23514');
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
