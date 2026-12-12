<?php

namespace Tests\Feature;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\PaymentSubmitterRole;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\ConfirmedPayment;
use App\Models\ConfirmedPaymentTransfer;
use App\Models\ConfirmedPaymentTransferAllocation;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ShortPaymentSettlementTest extends TestCase
{
    use RefreshDatabase;

    public function test_postgresql_schema_enforces_confirmed_payment_transfer_constraints_and_clear_roster_cleanup(): void
    {
        $transferColumns = DB::select(<<<'SQL'
            SELECT column_name, data_type, numeric_precision, numeric_scale
            FROM information_schema.columns
            WHERE table_schema = 'public'
              AND table_name = 'confirmed_payment_transfers'
              AND column_name = 'transfer_amount'
        SQL);

        $this->assertCount(1, $transferColumns);
        $this->assertSame('numeric', $transferColumns[0]->data_type);
        $this->assertSame(12, (int) $transferColumns[0]->numeric_precision);
        $this->assertSame(2, (int) $transferColumns[0]->numeric_scale);

        $transferAllocColumns = DB::select(<<<'SQL'
            SELECT column_name, data_type, numeric_precision, numeric_scale
            FROM information_schema.columns
            WHERE table_schema = 'public'
              AND table_name = 'confirmed_payment_transfer_allocations'
              AND column_name = 'allocated_amount'
        SQL);

        $this->assertCount(1, $transferAllocColumns);
        $this->assertSame('numeric', $transferAllocColumns[0]->data_type);
        $this->assertSame(12, (int) $transferAllocColumns[0]->numeric_precision);
        $this->assertSame(2, (int) $transferAllocColumns[0]->numeric_scale);

        $member = Member::factory()->create();
        $verifier = User::factory()->create(['member_id' => null]);
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $submissionA = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'submitted_amount' => '2000.00',
        ]);
        $attemptA = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submissionA->id,
            'submitted_amount' => '2000.00',
        ]);

        $submissionB = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'submitted_amount' => '900.00',
        ]);
        $attemptB = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submissionB->id,
            'submitted_amount' => '900.00',
        ]);

        $confirmedPayment = ConfirmedPayment::factory()->create([
            'payment_submission_id' => $submissionB->id,
            'payment_review_attempt_id' => $attemptB->id,
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $verifier->id,
        ]);

        $now = now()->utc();

        $this->assertInsertFailsWithSqlState('confirmed_payment_transfers', [
            'confirmed_payment_id' => $confirmedPayment->id,
            'payment_submission_id' => $submissionA->id,
            'payment_review_attempt_id' => $attemptA->id,
            'transfer_amount' => '0.00',
            'transfer_date' => '2026-06-10',
            'proof_sha256' => $attemptA->proof_sha256,
        ], '23514');

        $transferId = DB::table('confirmed_payment_transfers')->insertGetId([
            'confirmed_payment_id' => $confirmedPayment->id,
            'payment_submission_id' => $submissionA->id,
            'payment_review_attempt_id' => $attemptA->id,
            'transfer_amount' => '2000.00',
            'transfer_date' => '2026-06-10',
            'proof_sha256' => $attemptA->proof_sha256,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertInsertFailsWithSqlState('confirmed_payment_transfers', [
            'confirmed_payment_id' => $confirmedPayment->id,
            'payment_submission_id' => $submissionA->id,
            'payment_review_attempt_id' => $attemptB->id,
            'transfer_amount' => '900.00',
            'transfer_date' => '2026-06-15',
            'proof_sha256' => $attemptB->proof_sha256,
        ], '23505');

        $this->assertInsertFailsWithSqlState('confirmed_payment_transfers', [
            'confirmed_payment_id' => $confirmedPayment->id,
            'payment_submission_id' => $submissionB->id,
            'payment_review_attempt_id' => $attemptA->id,
            'transfer_amount' => '900.00',
            'transfer_date' => '2026-06-15',
            'proof_sha256' => $attemptB->proof_sha256,
        ], '23505');

        $this->assertInsertFailsWithSqlState('confirmed_payment_transfer_allocations', [
            'confirmed_payment_transfer_id' => $transferId,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '0.00',
        ], '23514');

        DB::table('confirmed_payment_transfer_allocations')->insert([
            'confirmed_payment_transfer_id' => $transferId,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '2000.00',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertInsertFailsWithSqlState('confirmed_payment_transfer_allocations', [
            'confirmed_payment_transfer_id' => $transferId,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '900.00',
        ], '23505');

        $this->artisan('acms:clear-test-roster')->assertSuccessful();

        $this->assertSame(0, DB::table('confirmed_payment_transfer_allocations')->count());
        $this->assertSame(0, DB::table('confirmed_payment_transfers')->count());
        $this->assertSame(0, ConfirmedPayment::query()->count());
        $this->assertSame(0, PaymentSubmission::query()->count());
    }

    public function test_short_payment_allows_distinct_additional_transfer_and_rejects_reused_proof_or_covered_competing_submission(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $staffSubmitter = User::factory()->create(['member_id' => null]);
        $staffSubmitter->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $fiscalYear = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Other Balance']);
        $otherObligation = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '500.00',
            'amount_owed' => '500.00',
            'status' => ObligationStatus::Active,
        ]);

        $firstProofBytes = "%PDF-1.4\n%synthetic-transfer-1-2000\n%%EOF\n";
        $secondProofBytes = "%PDF-1.4\n%synthetic-transfer-2-900\n%%EOF\n";
        $thirdProofBytes = "%PDF-1.4\n%synthetic-transfer-3-extra\n%%EOF\n";

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$obligation->id],
                'submitted_amount' => '2000.00',
                'transfer_date' => '2026-06-10',
                'proof_file' => UploadedFile::fake()->createWithContent('transfer-1.pdf', $firstProofBytes),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();

        $firstSubmission = PaymentSubmission::query()->sole();
        $firstAttempt = $firstSubmission->currentAttempt()->firstOrFail();

        $this->assertSame('2000.00', $firstSubmission->submitted_amount->toDecimalString());
        $this->assertSame('2026-06-10', $firstSubmission->transfer_date?->toDateString());
        $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $firstSubmission->status);
        $this->assertSame(1, $firstAttempt->attempt_number);
        $this->assertSame(0, ConfirmedPayment::query()->count());
        $this->assertSame(0, PaymentAllocation::query()->count());

        $guardStatus = app(ObligationSettlementGuard::class)->inspect($obligation);
        $this->assertFalse($guardStatus->hasConfirmedSettlement());
        $this->assertTrue($guardStatus->hasActiveAwaitingReviewSubmissions);
        $this->assertTrue($guardStatus->blocksMutation());

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$obligation->id],
                'submitted_amount' => '900.00',
                'transfer_date' => '2026-06-15',
                'additional_transfer_for_submission_id' => $firstSubmission->id,
                'proof_file' => UploadedFile::fake()->createWithContent('reused-transfer-1.pdf', $firstProofBytes),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasErrors('proof_file');

        $this->assertSame(1, PaymentSubmission::query()->count());
        $this->assertCount(1, Storage::disk('payment_proofs')->allFiles());

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$obligation->id, $otherObligation->id],
                'submitted_amount' => '1400.00',
                'transfer_date' => '2026-06-15',
                'proof_file' => UploadedFile::fake()->createWithContent('mismatched-set.pdf', $secondProofBytes),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasErrors('obligation_ids');

        $this->assertSame(1, PaymentSubmission::query()->count());

        $this->actingAs($staffSubmitter)
            ->from("/staff/finance/payment-submissions?member={$member->id}")
            ->post("/staff/finance/members/{$member->id}/payment-submissions", [
                'obligation_ids' => [$obligation->id],
                'submitted_amount' => '900.00',
                'transfer_date' => '2026-06-15',
                'additional_transfer_for_submission_id' => $firstSubmission->id,
                'proof_file' => UploadedFile::fake()->createWithContent('transfer-2.pdf', $secondProofBytes),
            ])
            ->assertRedirect("/staff/finance/payment-submissions?member={$member->id}")
            ->assertSessionHasNoErrors();

        $submissions = PaymentSubmission::query()->orderBy('id')->get();
        $this->assertCount(2, $submissions);

        $secondSubmission = $submissions[1];
        $secondAttempt = $secondSubmission->currentAttempt()->firstOrFail();

        $this->assertSame(PaymentSubmitterRole::StaffOnBehalf, $secondSubmission->submitted_by_role);
        $this->assertSame('900.00', $secondSubmission->submitted_amount->toDecimalString());
        $this->assertSame('2026-06-15', $secondSubmission->transfer_date?->toDateString());
        $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $secondSubmission->status);
        $this->assertSame(1, $secondAttempt->attempt_number);
        $this->assertNull($secondAttempt->previous_attempt_id);
        $this->assertSame(PaymentReviewDecision::Pending, $secondAttempt->decision);
        $this->assertNotSame($firstAttempt->proof_sha256, $secondAttempt->proof_sha256);
        $this->assertSame(1, $firstSubmission->attempts()->count());
        $this->assertCount(2, Storage::disk('payment_proofs')->allFiles());

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$obligation->id],
                'submitted_amount' => '100.00',
                'transfer_date' => '2026-06-16',
                'proof_file' => UploadedFile::fake()->createWithContent('transfer-3.pdf', $thirdProofBytes),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasErrors('obligation_ids');

        $this->assertSame(2, PaymentSubmission::query()->count());
        $this->assertCount(2, Storage::disk('payment_proofs')->allFiles());
    }

    public function test_exact_aggregate_settlement_applies_once_preserves_dated_proofs_and_per_transfer_allocations_and_blocks_reused_proof(): void
    {
        Storage::fake('payment_proofs');

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);
        $assessmentsStaff = User::factory()->create(['member_id' => null]);
        $assessmentsStaff->grantPermission(Permission::ManageFinanceAssessments);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();

        $fiscalYear = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);
        $dues = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Synthetic Small Due']);
        $hundredDue = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '100.00',
            'amount_owed' => '100.00',
            'status' => ObligationStatus::Active,
        ]);

        $anotherDue = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '500.00',
            'amount_owed' => '500.00',
            'status' => ObligationStatus::Active,
        ]);

        $proof1Bytes = "%PDF-1.4\n%dues-2000-june-10\n%%EOF\n";
        $proof2Bytes = "%PDF-1.4\n%dues-900-june-15\n%%EOF\n";

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$dues->id],
                'submitted_amount' => '2000.00',
                'transfer_date' => '2026-06-10',
                'proof_file' => UploadedFile::fake()->createWithContent('transfer-2000.pdf', $proof1Bytes),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();

        $sub1 = PaymentSubmission::query()->orderBy('id')->firstOrFail();
        $att1 = $sub1->currentAttempt()->firstOrFail();

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$sub1->id}")
            ->post("/staff/finance/verifications/{$sub1->id}/confirm", [
                'payment_review_attempt_id' => $att1->id,
                'allocations' => [
                    ['obligation_id' => $dues->id, 'allocated_amount' => '2900.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$sub1->id}")
            ->assertSessionHasErrors('allocations');

        $this->assertSame(0, ConfirmedPayment::query()->count());

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$dues->id],
                'submitted_amount' => '900.00',
                'transfer_date' => '2026-06-15',
                'additional_transfer_for_submission_id' => $sub1->id,
                'proof_file' => UploadedFile::fake()->createWithContent('transfer-900.pdf', $proof2Bytes),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();

        $sub2 = PaymentSubmission::query()->orderByDesc('id')->firstOrFail();
        $att2 = $sub2->currentAttempt()->firstOrFail();

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$sub2->id}")
            ->post("/staff/finance/verifications/{$sub2->id}/confirm", [
                'payment_review_attempt_id' => $att2->id,
                'additional_transfers' => [
                    ['payment_submission_id' => $sub2->id, 'payment_review_attempt_id' => $att2->id],
                ],
                'allocations' => [
                    ['obligation_id' => $dues->id, 'allocated_amount' => '2900.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$sub2->id}")
            ->assertSessionHasErrors('additional_transfers');

        $this->actingAs($verifier)
            ->postJson("/staff/finance/verifications/{$sub2->id}/confirm", [
                'payment_review_attempt_id' => $att2->id,
                'additional_transfers' => [
                    ['payment_submission_id' => $sub1->id, 'payment_review_attempt_id' => $att1->id + 999],
                ],
                'allocations' => [
                    ['obligation_id' => $dues->id, 'allocated_amount' => '2900.00'],
                ],
            ])
            ->assertStatus(409)
            ->assertJsonValidationErrors('payment_review_attempt_id');

        $this->assertSame(0, ConfirmedPayment::query()->count());

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$sub2->id}")
            ->post("/staff/finance/verifications/{$sub2->id}/confirm", [
                'payment_review_attempt_id' => $att2->id,
                'additional_transfers' => [
                    ['payment_submission_id' => $sub1->id, 'payment_review_attempt_id' => $att1->id],
                ],
                'allocations' => [
                    ['obligation_id' => $dues->id, 'allocated_amount' => '2900.00'],
                ],
                'decision_notes' => 'Synthetic authorized aggregate settlement across two dated bank transfers.',
            ])
            ->assertRedirect("/staff/finance/verifications/{$sub2->id}")
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $sub1->refresh();
        $sub2->refresh();
        $att1->refresh();
        $att2->refresh();

        $this->assertSame(PaymentSubmissionStatus::Confirmed, $sub1->status);
        $this->assertSame(PaymentSubmissionStatus::Confirmed, $sub2->status);
        $this->assertSame(PaymentReviewDecision::Approved, $att1->decision);
        $this->assertSame(PaymentReviewDecision::Approved, $att2->decision);

        $confirmedPayment = ConfirmedPayment::query()->sole();
        $this->assertSame('2900.00', $confirmedPayment->confirmed_amount->toDecimalString());
        $this->assertSame($verifier->id, $confirmedPayment->approved_by_user_id);

        $allocation = PaymentAllocation::query()->sole();
        $this->assertSame($dues->id, $allocation->obligation_id);
        $this->assertSame('2900.00', $allocation->allocated_amount->toDecimalString());

        $transfers = ConfirmedPaymentTransfer::query()
            ->with('allocations')
            ->where('confirmed_payment_id', $confirmedPayment->id)
            ->orderBy('transfer_date')
            ->get();

        $this->assertCount(2, $transfers);
        $this->assertSame($sub1->id, $transfers[0]->payment_submission_id);
        $this->assertSame($att1->id, $transfers[0]->payment_review_attempt_id);
        $this->assertSame('2000.00', $transfers[0]->transfer_amount->toDecimalString());
        $this->assertSame('2026-06-10', $transfers[0]->transfer_date?->toDateString());
        $this->assertSame($att1->proof_sha256, $transfers[0]->proof_sha256);
        $this->assertCount(1, $transfers[0]->allocations);
        $this->assertSame('2000.00', $transfers[0]->allocations[0]->allocated_amount->toDecimalString());

        $this->assertSame($sub2->id, $transfers[1]->payment_submission_id);
        $this->assertSame($att2->id, $transfers[1]->payment_review_attempt_id);
        $this->assertSame('900.00', $transfers[1]->transfer_amount->toDecimalString());
        $this->assertSame('2026-06-15', $transfers[1]->transfer_date?->toDateString());
        $this->assertSame($att2->proof_sha256, $transfers[1]->proof_sha256);
        $this->assertCount(1, $transfers[1]->allocations);
        $this->assertSame('900.00', $transfers[1]->allocations[0]->allocated_amount->toDecimalString());

        $this->actingAs($verifier)
            ->postJson("/staff/finance/verifications/{$sub1->id}/confirm", [
                'payment_review_attempt_id' => $att1->id,
                'allocations' => [
                    ['obligation_id' => $dues->id, 'allocated_amount' => '2900.00'],
                ],
            ])
            ->assertStatus(409);

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$anotherDue->id],
                'submitted_amount' => '500.00',
                'transfer_date' => '2026-06-20',
                'proof_file' => UploadedFile::fake()->createWithContent('reused-confirmed-proof.pdf', $proof1Bytes),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasErrors('proof_file');

        $this->actingAs($assessmentsStaff)
            ->from('/staff/finance/assessments')
            ->post("/staff/finance/obligations/{$dues->id}/void", [
                'reason' => 'Must remain blocked after aggregate confirmation.',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('obligation');

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$hundredDue->id],
                'submitted_amount' => '60.00',
                'transfer_date' => '2026-06-11',
                'proof_file' => UploadedFile::fake()->createWithContent('transfer-60.pdf', "%PDF-1.4\n%due-60\n%%EOF\n"),
            ])
            ->assertSessionHasNoErrors();

        $sub60 = PaymentSubmission::query()->orderByDesc('id')->firstOrFail();
        $att60 = $sub60->currentAttempt()->firstOrFail();

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$hundredDue->id],
                'submitted_amount' => '40.00',
                'transfer_date' => '2026-06-14',
                'additional_transfer_for_submission_id' => $sub60->id,
                'proof_file' => UploadedFile::fake()->createWithContent('transfer-40.pdf', "%PDF-1.4\n%due-40\n%%EOF\n"),
            ])
            ->assertSessionHasNoErrors();

        $sub40 = PaymentSubmission::query()->orderByDesc('id')->firstOrFail();
        $att40 = $sub40->currentAttempt()->firstOrFail();

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$sub60->id}")
            ->post("/staff/finance/verifications/{$sub60->id}/confirm", [
                'payment_review_attempt_id' => $att60->id,
                'additional_transfers' => [
                    ['payment_submission_id' => $sub40->id, 'payment_review_attempt_id' => $att40->id],
                ],
                'allocations' => [
                    ['obligation_id' => $hundredDue->id, 'allocated_amount' => '100.00'],
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, ConfirmedPayment::query()->count());
        $this->assertSame(2, PaymentAllocation::query()->count());
        $this->assertSame(4, ConfirmedPaymentTransfer::query()->count());
        $this->assertSame(4, ConfirmedPaymentTransferAllocation::query()->count());
    }

    public function test_aggregate_confirmation_rejects_excess_shortfall_duplicate_proof_sha_mismatched_obligations_and_unauthorized_actors(): void
    {
        Storage::fake('payment_proofs');

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Arrears']);

        $obligation = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $otherObligation = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '900.00',
            'amount_owed' => '900.00',
            'status' => ObligationStatus::Active,
        ]);

        $sub1 = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '2000.00',
            'transfer_date' => '2026-06-10',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $sub1->id,
            'obligation_id' => $obligation->id,
        ]);
        $att1 = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $sub1->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '2000.00',
            'transfer_date' => '2026-06-10',
            'proof_sha256' => hash('sha256', 'transfer-1-bytes'),
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $subExcess = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1000.00',
            'transfer_date' => '2026-06-15',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $subExcess->id,
            'obligation_id' => $obligation->id,
        ]);
        $attExcess = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $subExcess->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1000.00',
            'transfer_date' => '2026-06-15',
            'proof_sha256' => hash('sha256', 'transfer-excess-bytes'),
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $this->actingAs($memberUser)
            ->post("/staff/finance/verifications/{$sub1->id}/confirm", [
                'payment_review_attempt_id' => $att1->id,
                'additional_transfers' => [
                    ['payment_submission_id' => $subExcess->id, 'payment_review_attempt_id' => $attExcess->id],
                ],
                'allocations' => [
                    ['obligation_id' => $obligation->id, 'allocated_amount' => '2900.00'],
                ],
            ])
            ->assertForbidden();

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$sub1->id}")
            ->post("/staff/finance/verifications/{$sub1->id}/confirm", [
                'payment_review_attempt_id' => $att1->id,
                'additional_transfers' => [
                    ['payment_submission_id' => $subExcess->id, 'payment_review_attempt_id' => $attExcess->id],
                ],
                'allocations' => [
                    ['obligation_id' => $obligation->id, 'allocated_amount' => '2900.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$sub1->id}")
            ->assertSessionHasErrors('allocations');

        $subShort = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '500.00',
            'transfer_date' => '2026-06-14',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $subShort->id,
            'obligation_id' => $obligation->id,
        ]);
        $attShort = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $subShort->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '500.00',
            'transfer_date' => '2026-06-14',
            'proof_sha256' => hash('sha256', 'transfer-short-bytes'),
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$sub1->id}")
            ->post("/staff/finance/verifications/{$sub1->id}/confirm", [
                'payment_review_attempt_id' => $att1->id,
                'additional_transfers' => [
                    ['payment_submission_id' => $subShort->id, 'payment_review_attempt_id' => $attShort->id],
                ],
                'allocations' => [
                    ['obligation_id' => $obligation->id, 'allocated_amount' => '2900.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$sub1->id}")
            ->assertSessionHasErrors('allocations');

        $subDuplicateSha = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '900.00',
            'transfer_date' => '2026-06-16',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $subDuplicateSha->id,
            'obligation_id' => $obligation->id,
        ]);
        $attDuplicateSha = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $subDuplicateSha->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '900.00',
            'transfer_date' => '2026-06-16',
            'proof_sha256' => $att1->proof_sha256,
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$sub1->id}")
            ->post("/staff/finance/verifications/{$sub1->id}/confirm", [
                'payment_review_attempt_id' => $att1->id,
                'additional_transfers' => [
                    ['payment_submission_id' => $subDuplicateSha->id, 'payment_review_attempt_id' => $attDuplicateSha->id],
                ],
                'allocations' => [
                    ['obligation_id' => $obligation->id, 'allocated_amount' => '2900.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$sub1->id}")
            ->assertSessionHasErrors('additional_transfers');

        $subMismatched = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '900.00',
            'transfer_date' => '2026-06-17',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $subMismatched->id,
            'obligation_id' => $otherObligation->id,
        ]);
        $attMismatched = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $subMismatched->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '900.00',
            'transfer_date' => '2026-06-17',
            'proof_sha256' => hash('sha256', 'transfer-mismatched-bytes'),
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$sub1->id}")
            ->post("/staff/finance/verifications/{$sub1->id}/confirm", [
                'payment_review_attempt_id' => $att1->id,
                'additional_transfers' => [
                    ['payment_submission_id' => $subMismatched->id, 'payment_review_attempt_id' => $attMismatched->id],
                ],
                'allocations' => [
                    ['obligation_id' => $obligation->id, 'allocated_amount' => '2900.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$sub1->id}")
            ->assertSessionHasErrors('additional_transfers');

        $this->assertSame(0, ConfirmedPayment::query()->count());
        $this->assertSame(0, PaymentAllocation::query()->count());
        $this->assertSame(0, ConfirmedPaymentTransfer::query()->count());
        $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $sub1->fresh()?->status);
    }

    public function test_multi_obligation_aggregate_confirmation_records_exact_per_transfer_allocations_without_double_counting(): void
    {
        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Split Balance']);

        $obligationA = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2000.00',
            'amount_owed' => '2000.00',
            'status' => ObligationStatus::Active,
        ]);
        $obligationB = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '900.00',
            'amount_owed' => '900.00',
            'status' => ObligationStatus::Active,
        ]);

        $sub1 = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1500.00',
            'transfer_date' => '2026-06-10',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create(['payment_submission_id' => $sub1->id, 'obligation_id' => $obligationA->id]);
        PaymentSubmissionObligation::query()->create(['payment_submission_id' => $sub1->id, 'obligation_id' => $obligationB->id]);
        $att1 = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $sub1->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1500.00',
            'transfer_date' => '2026-06-10',
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $sub2 = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1400.00',
            'transfer_date' => '2026-06-15',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create(['payment_submission_id' => $sub2->id, 'obligation_id' => $obligationA->id]);
        PaymentSubmissionObligation::query()->create(['payment_submission_id' => $sub2->id, 'obligation_id' => $obligationB->id]);
        $att2 = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $sub2->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1400.00',
            'transfer_date' => '2026-06-15',
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$sub1->id}")
            ->post("/staff/finance/verifications/{$sub1->id}/confirm", [
                'payment_review_attempt_id' => $att1->id,
                'additional_transfers' => [
                    ['payment_submission_id' => $sub2->id, 'payment_review_attempt_id' => $att2->id],
                ],
                'allocations' => [
                    ['obligation_id' => $obligationA->id, 'allocated_amount' => '2000.00'],
                    ['obligation_id' => $obligationB->id, 'allocated_amount' => '900.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$sub1->id}")
            ->assertSessionHasNoErrors();

        $confirmedPayment = ConfirmedPayment::query()->sole();
        $this->assertSame('2900.00', $confirmedPayment->confirmed_amount->toDecimalString());

        $allocations = PaymentAllocation::query()->orderBy('obligation_id')->get();
        $this->assertCount(2, $allocations);
        $this->assertSame('2000.00', $allocations[0]->allocated_amount->toDecimalString());
        $this->assertSame('900.00', $allocations[1]->allocated_amount->toDecimalString());

        $transfers = ConfirmedPaymentTransfer::query()
            ->with('allocations')
            ->orderBy('transfer_date')
            ->get();

        $this->assertCount(2, $transfers);
        $this->assertSame('1500.00', $transfers[0]->transfer_amount->toDecimalString());
        $this->assertCount(1, $transfers[0]->allocations);
        $this->assertSame($obligationA->id, $transfers[0]->allocations[0]->obligation_id);
        $this->assertSame('1500.00', $transfers[0]->allocations[0]->allocated_amount->toDecimalString());

        $this->assertSame('1400.00', $transfers[1]->transfer_amount->toDecimalString());
        $this->assertCount(2, $transfers[1]->allocations);
        $this->assertSame($obligationA->id, $transfers[1]->allocations[0]->obligation_id);
        $this->assertSame('500.00', $transfers[1]->allocations[0]->allocated_amount->toDecimalString());
        $this->assertSame($obligationB->id, $transfers[1]->allocations[1]->obligation_id);
        $this->assertSame('900.00', $transfers[1]->allocations[1]->allocated_amount->toDecimalString());
    }

    public function test_verification_views_member_portal_and_fr01_fr02_fr03_reconcile_short_payment_through_aggregate_settlement(): void
    {
        Storage::fake('payment_proofs');

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-05 02:00:00', 'UTC'));

            $verifier = User::factory()->create(['member_id' => null]);
            $verifier->grantPermission(Permission::VerifyPayments);
            $verifier->grantPermission(Permission::ViewFinancialReports);

            $member = Member::factory()->create();
            $memberUser = User::factory()->forMember($member)->create();

            $fiscalYear = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);
            $dues = Obligation::factory()->create([
                'member_id' => $member->id,
                'obligation_kind' => ObligationKind::AnnualDues,
                'fiscal_year_id' => $fiscalYear->id,
                'original_amount_owed' => '2900.00',
                'amount_owed' => '2900.00',
                'status' => ObligationStatus::Active,
                'assigned_at' => CarbonImmutable::parse('2026-06-05 02:00:00', 'UTC'),
                'assigned_date_unknown' => false,
            ]);

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-10 04:00:00', 'UTC'));

            $this->actingAs($memberUser)
                ->from('/obligations')
                ->post('/obligations/submissions', [
                    'obligation_ids' => [$dues->id],
                    'submitted_amount' => '2000.00',
                    'transfer_date' => '2026-06-10',
                    'proof_file' => UploadedFile::fake()->createWithContent('short-2000.pdf', "%PDF-1.4\n%reconcile-2000\n%%EOF\n"),
                ])
                ->assertSessionHasNoErrors();

            $sub1 = PaymentSubmission::query()->sole();
            $att1 = $sub1->currentAttempt()->firstOrFail();

            $this->actingAs($memberUser)
                ->get('/obligations')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('groups.0.obligations.0.displayStatus', 'awaiting_review')
                    ->where('groups.0.obligations.0.canSelectForSubmission', false)
                    ->where('submissions.0.canSubmitAdditionalTransfer', true)
                    ->where('submissions.0.relatedTransfersSummary.coveredObligationsTotal', '2900.00')
                    ->where('submissions.0.relatedTransfersSummary.pendingAggregateAmount', '2000.00')
                    ->where('submissions.0.relatedTransfersSummary.remainingResidualAmount', '900.00')
                    ->where('submissions.0.relatedTransfersSummary.pendingTransferCount', 1)
                );

            $this->actingAs($verifier)
                ->get("/staff/finance/verifications/{$sub1->id}")
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('relatedTransfers.coveredObligationsTotal', '2900.00')
                    ->where('relatedTransfers.awaitingTransfersTotal', '2000.00')
                    ->where('relatedTransfers.remainingResidualAmount', '900.00')
                    ->where('relatedTransfers.aggregateVarianceState', 'shortfall')
                    ->where('relatedTransfers.aggregateVarianceAmount', '-900.00')
                    ->where('relatedTransfers.canConfirmAggregate', false)
                    ->has('relatedTransfers.awaitingTransfers', 1)
                    ->has('relatedTransfers.companionAwaitingTransfers', 0)
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/recorded-activity?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.distinctSubmissionsCount', 1)
                    ->where('summary.totalAttemptsCount', 1)
                    ->where('summary.pendingAttemptsCount', 1)
                    ->where('summary.recordedAttemptAmountTotal', '2000.00')
                    ->where('summary.isRecognizedCollections', false)
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/verified-collections?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.confirmedPaymentsCount', 0)
                    ->where('summary.confirmedAmountTotal', '0.00')
                    ->where('summary.allocatedAmountTotal', '0.00')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/outstanding?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.totalUnsettledCount', 1)
                    ->where('summary.awaitingReviewCount', 1)
                    ->where('summary.totalUnsettledAmountTotal', '2900.00')
                    ->where('summary.awaitingReviewAmountTotal', '2900.00')
                );

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 04:00:00', 'UTC'));

            $this->actingAs($memberUser)
                ->from('/obligations')
                ->post('/obligations/submissions', [
                    'obligation_ids' => [$dues->id],
                    'submitted_amount' => '900.00',
                    'transfer_date' => '2026-06-15',
                    'additional_transfer_for_submission_id' => $sub1->id,
                    'proof_file' => UploadedFile::fake()->createWithContent('topup-900.pdf', "%PDF-1.4\n%reconcile-900\n%%EOF\n"),
                ])
                ->assertSessionHasNoErrors();

            $sub2 = PaymentSubmission::query()->orderByDesc('id')->firstOrFail();
            $att2 = $sub2->currentAttempt()->firstOrFail();

            $this->actingAs($memberUser)
                ->get('/obligations')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('submissions.0.canSubmitAdditionalTransfer', false)
                    ->where('submissions.0.relatedTransfersSummary.pendingAggregateAmount', '2900.00')
                    ->where('submissions.0.relatedTransfersSummary.remainingResidualAmount', '0.00')
                    ->where('submissions.0.relatedTransfersSummary.pendingTransferCount', 2)
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/verifications')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->has('submissions', 2)
                    ->where('submissions.0.relatedAwaitingTransfersCount', 2)
                    ->where('submissions.0.relatedAggregateAmount', '2900.00')
                    ->where('submissions.0.relatedResidualAmount', '0.00')
                    ->where('submissions.0.relatedAggregateState', 'exact_match')
                );

            $this->actingAs($verifier)
                ->get("/staff/finance/verifications/{$sub2->id}")
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('relatedTransfers.awaitingTransfersTotal', '2900.00')
                    ->where('relatedTransfers.remainingResidualAmount', '0.00')
                    ->where('relatedTransfers.aggregateVarianceState', 'exact_match')
                    ->where('relatedTransfers.canConfirmAggregate', true)
                    ->has('relatedTransfers.awaitingTransfers', 2)
                    ->has('relatedTransfers.companionAwaitingTransfers', 1)
                    ->where('relatedTransfers.companionAwaitingTransfers.0.submissionId', (string) $sub1->id)
                    ->where('relatedTransfers.companionAwaitingTransfers.0.attemptId', (string) $att1->id)
                    ->where('relatedTransfers.companionAwaitingTransfers.0.submittedAmount', '2000.00')
                    ->where('relatedTransfers.companionAwaitingTransfers.0.transferDate', '2026-06-10')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/recorded-activity?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.distinctSubmissionsCount', 2)
                    ->where('summary.totalAttemptsCount', 2)
                    ->where('summary.pendingAttemptsCount', 2)
                    ->where('summary.recordedAttemptAmountTotal', '2900.00')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/verified-collections?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.confirmedPaymentsCount', 0)
                    ->where('summary.confirmedAmountTotal', '0.00')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/outstanding?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.totalUnsettledCount', 1)
                    ->where('summary.awaitingReviewCount', 1)
                    ->where('summary.totalUnsettledAmountTotal', '2900.00')
                );

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-18 04:00:00', 'UTC'));

            $this->actingAs($verifier)
                ->from("/staff/finance/verifications/{$sub2->id}")
                ->post("/staff/finance/verifications/{$sub2->id}/confirm", [
                    'payment_review_attempt_id' => $att2->id,
                    'additional_transfers' => [
                        ['payment_submission_id' => $sub1->id, 'payment_review_attempt_id' => $att1->id],
                    ],
                    'allocations' => [
                        ['obligation_id' => $dues->id, 'allocated_amount' => '2900.00'],
                    ],
                    'decision_notes' => 'Verified both dated transfers against bank records.',
                ])
                ->assertRedirect("/staff/finance/verifications/{$sub2->id}")
                ->assertSessionHasNoErrors();

            foreach ([$sub1->id, $sub2->id] as $submissionId) {
                $this->actingAs($verifier)
                    ->get("/staff/finance/verifications/{$submissionId}")
                    ->assertOk()
                    ->assertInertia(fn (Assert $page): Assert => $page
                        ->where('submission.status', 'confirmed')
                        ->where('submission.confirmedPayment.confirmedAmount', '2900.00')
                        ->has('submission.confirmedPayment.transfers', 2)
                        ->where('submission.confirmedPayment.transfers.0.submissionId', (string) $sub1->id)
                        ->where('submission.confirmedPayment.transfers.0.transferAmount', '2000.00')
                        ->where('submission.confirmedPayment.transfers.0.transferDate', '2026-06-10')
                        ->where('submission.confirmedPayment.transfers.0.allocations.0.allocatedAmount', '2000.00')
                        ->where('submission.confirmedPayment.transfers.1.submissionId', (string) $sub2->id)
                        ->where('submission.confirmedPayment.transfers.1.transferAmount', '900.00')
                        ->where('submission.confirmedPayment.transfers.1.transferDate', '2026-06-15')
                        ->where('submission.confirmedPayment.transfers.1.allocations.0.allocatedAmount', '900.00')
                    );
            }

            $this->actingAs($memberUser)
                ->get('/obligations')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('groups.0.obligations.0.displayStatus', 'paid')
                    ->where('summary.paidCount', 1)
                    ->where('summary.awaitingReviewCount', 0)
                    ->where('summary.totalUnpaidAmount', '0.00')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/recorded-activity?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.distinctSubmissionsCount', 2)
                    ->where('summary.totalAttemptsCount', 2)
                    ->where('summary.pendingAttemptsCount', 0)
                    ->where('summary.approvedAttemptsCount', 2)
                    ->where('summary.recordedAttemptAmountTotal', '2900.00')
                    ->where('summary.isRecognizedCollections', false)
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/verified-collections?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.confirmedPaymentsCount', 1)
                    ->where('summary.allocationsCount', 1)
                    ->where('summary.confirmedAmountTotal', '2900.00')
                    ->where('summary.allocatedAmountTotal', '2900.00')
                    ->where('summary.assessedAmountTotal', '2900.00')
                    ->where('summary.duesAssessmentsCount', 1)
                    ->where('summary.duesAssessmentsAllocatedTotal', '2900.00')
                    ->has('rows', 1)
                    ->has('rows.0.transfers', 2)
                    ->where('rows.0.transfers.0.submissionId', (string) $sub1->id)
                    ->where('rows.0.transfers.0.transferAmount', '2000.00')
                    ->where('rows.0.transfers.0.transferDate', '2026-06-10')
                    ->where('rows.0.transfers.1.submissionId', (string) $sub2->id)
                    ->where('rows.0.transfers.1.transferAmount', '900.00')
                    ->where('rows.0.transfers.1.transferDate', '2026-06-15')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/outstanding?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.totalUnsettledCount', 0)
                    ->where('summary.totalUnsettledAmountTotal', '0.00')
                );
        } finally {
            CarbonImmutable::setTestNow();
        }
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
