<?php

namespace Tests\Feature;

use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentDeclineReason;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\ObligationEvent;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentSubmissionCompetingAndGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_competing_submissions_targeting_voided_paid_or_awaiting_review_obligations_are_rejected_and_use_ascending_id_locks(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create();
        $user = User::factory()->forMember($member)->create();
        $balanceDefinition = BalanceDefinition::factory()->create();

        $voided = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'amount_owed' => '1000.00',
            'original_amount_owed' => '1000.00',
            'status' => ObligationStatus::Voided,
            'voided_at' => now()->utc(),
        ]);

        $paid = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'amount_owed' => '1200.00',
            'original_amount_owed' => '1200.00',
            'status' => ObligationStatus::Active,
        ]);

        $confirmedSubmission = PaymentSubmission::factory()->confirmed()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $user->id,
            'submitted_amount' => '1200.00',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $confirmedSubmission->id,
            'obligation_id' => $paid->id,
        ]);
        PaymentReviewAttempt::factory()->approved()->create([
            'payment_submission_id' => $confirmedSubmission->id,
            'submitted_by_user_id' => $user->id,
            'submitted_amount' => '1200.00',
        ]);

        $openA = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'amount_owed' => '1500.00',
            'original_amount_owed' => '1500.00',
            'status' => ObligationStatus::Active,
        ]);

        $openB = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'amount_owed' => '800.00',
            'original_amount_owed' => '800.00',
            'status' => ObligationStatus::Active,
        ]);

        $queries = [];
        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $this->actingAs($user)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$openB->id, $openA->id],
                'submitted_amount' => '2300.00',
                'proof_file' => $this->validPdfUpload('first.pdf'),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();

        $sawAscendingLock = false;

        foreach ($queries as $sql) {
            if (
                str_contains($sql, 'from "obligations"')
                && str_contains($sql, 'order by "id" asc')
                && str_contains($sql, 'for update')
            ) {
                $sawAscendingLock = true;
                break;
            }
        }

        $this->assertTrue($sawAscendingLock);
        $this->assertCount(1, Storage::disk('payment_proofs')->allFiles());

        foreach ([[$voided->id], [$paid->id], [$openA->id], [$openA->id, $openB->id]] as $blockedIds) {
            $this->actingAs($user)
                ->from('/obligations')
                ->post('/obligations/submissions', [
                    'obligation_ids' => $blockedIds,
                    'submitted_amount' => '1000.00',
                    'proof_file' => $this->validPdfUpload('competing.pdf'),
                ])
                ->assertRedirect('/obligations')
                ->assertSessionHasErrors('obligation_ids');
        }

        $this->assertSame(2, PaymentSubmission::query()->count());
        $this->assertCount(1, Storage::disk('payment_proofs')->allFiles());
    }

    public function test_live_settlement_guard_blocks_revising_or_voiding_obligations_under_active_review_and_allows_declined_only(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $staffOperator = User::factory()->create(['member_id' => null]);
        $staffOperator->grantPermission(Permission::ManageFinanceAssessments);

        $balanceDefinition = BalanceDefinition::factory()->create();

        $underReviewObligation = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1500.00',
            'amount_owed' => '1500.00',
            'status' => ObligationStatus::Active,
        ]);

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$underReviewObligation->id],
                'submitted_amount' => '1500.00',
                'proof_file' => $this->validPdfUpload('review.pdf'),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();

        $this->actingAs($staffOperator)
            ->from('/staff/finance/assessments')
            ->patch("/staff/finance/obligations/{$underReviewObligation->id}", [
                'amount_owed' => '1400.00',
                'reason' => 'Should be rejected while awaiting review.',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('obligation');

        $this->actingAs($staffOperator)
            ->from('/staff/finance/assessments')
            ->post("/staff/finance/obligations/{$underReviewObligation->id}/void", [
                'reason' => 'Should be rejected while awaiting review.',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('obligation');

        $underReviewObligation->refresh();
        $this->assertSame('1500.00', $underReviewObligation->amount_owed->toDecimalString());
        $this->assertSame(ObligationStatus::Active, $underReviewObligation->status);
        $this->assertSame(0, ObligationEvent::query()->count());

        $declinedOnlyObligation = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::HistoricalBalance,
            'original_amount_owed' => '1800.00',
            'amount_owed' => '1800.00',
            'status' => ObligationStatus::Active,
        ]);

        $declinedSubmission = PaymentSubmission::factory()->declined()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1800.00',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $declinedSubmission->id,
            'obligation_id' => $declinedOnlyObligation->id,
        ]);
        PaymentReviewAttempt::factory()
            ->declined(PaymentDeclineReason::UnreadableOrWrongProof)
            ->create([
                'payment_submission_id' => $declinedSubmission->id,
                'submitted_by_user_id' => $memberUser->id,
                'submitted_amount' => '1800.00',
            ]);

        $this->actingAs($staffOperator)
            ->from('/staff/finance/assessments')
            ->patch("/staff/finance/obligations/{$declinedOnlyObligation->id}", [
                'amount_owed' => '1750.00',
                'reason' => 'Allowed because prior submission was declined.',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();

        $declinedOnlyObligation->refresh();
        $this->assertSame('1750.00', $declinedOnlyObligation->amount_owed->toDecimalString());

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$declinedOnlyObligation->id],
                'submitted_amount' => '1750.00',
                'proof_file' => $this->validPdfUpload('resubmitted.pdf'),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();
    }

    public function test_clear_test_roster_command_clears_payment_submissions_and_linked_attempts_cleanly(): void
    {
        $member = Member::factory()->create();
        $user = User::factory()->forMember($member)->create();
        $obligation = Obligation::factory()->create(['member_id' => $member->id]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $user->id,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);

        $attemptOne = PaymentReviewAttempt::factory()->declined()->create([
            'payment_submission_id' => $submission->id,
            'attempt_number' => 1,
            'previous_attempt_id' => null,
            'is_current' => false,
            'submitted_by_user_id' => $user->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'attempt_number' => 2,
            'previous_attempt_id' => $attemptOne->id,
            'is_current' => true,
            'submitted_by_user_id' => $user->id,
        ]);

        $this->artisan('acms:clear-test-roster')->assertSuccessful();

        $this->assertSame(0, PaymentReviewAttempt::query()->count());
        $this->assertSame(0, PaymentSubmissionObligation::query()->count());
        $this->assertSame(0, PaymentSubmission::query()->count());
        $this->assertSame(0, Obligation::query()->count());
        $this->assertSame(0, Member::query()->count());
    }

    private function validPdfUpload(string $filename): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $filename,
            "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n",
        );
    }
}
