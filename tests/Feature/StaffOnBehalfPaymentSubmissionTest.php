<?php

namespace Tests\Feature;

use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\PaymentSubmitterRole;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\ConfirmedPayment;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class StaffOnBehalfPaymentSubmissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_on_behalf_endpoints_deny_guests_members_outsiders_and_staff_without_submit_on_behalf_permission(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create([
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberUser = User::factory()->forMember($member)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $otherStaff = User::factory()->create(['member_id' => null]);
        $otherStaff->grantPermission(Permission::BrowseRoster);
        $otherStaff->grantPermission(Permission::ManageMembers);
        $otherStaff->grantPermission(Permission::ManageFinanceSchedules);
        $otherStaff->grantPermission(Permission::ManageFinanceAssessments);
        $otherStaff->grantPermission(Permission::VerifyPayments);

        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'amount_owed' => '2900.00',
            'original_amount_owed' => '2900.00',
        ]);

        $declinedSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'status' => PaymentSubmissionStatus::Declined,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $declinedSubmission->id,
            'obligation_id' => $obligation->id,
        ]);
        PaymentReviewAttempt::factory()->declined()->create([
            'payment_submission_id' => $declinedSubmission->id,
            'submitted_by_user_id' => $memberUser->id,
            'is_current' => true,
        ]);

        $storePayload = [
            'obligation_ids' => [$obligation->id],
            'submitted_amount' => '2900.00',
            'transfer_date' => '2026-06-15',
            'proof_file' => $this->validPdfUpload('unauthorized-store.pdf'),
        ];

        $replacePayload = [
            'submitted_amount' => '2900.00',
            'proof_file' => $this->validPdfUpload('unauthorized-replace.pdf'),
        ];

        $this->get('/staff/finance/payment-submissions')
            ->assertRedirect('/login');
        $this->post("/staff/finance/members/{$member->id}/payment-submissions", $storePayload)
            ->assertRedirect('/login');
        $this->post("/staff/finance/payment-submissions/{$declinedSubmission->id}/replace", $replacePayload)
            ->assertRedirect('/login');

        foreach ([$memberUser, $outsider, $otherStaff] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->get('/staff/finance/payment-submissions')
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->post("/staff/finance/members/{$member->id}/payment-submissions", $storePayload)
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->post("/staff/finance/payment-submissions/{$declinedSubmission->id}/replace", $replacePayload)
                ->assertForbidden();
        }

        $this->assertSame(1, PaymentSubmission::query()->count());
        $this->assertSame(1, PaymentReviewAttempt::query()->count());
        $this->assertSame([], Storage::disk('payment_proofs')->allFiles());
    }

    public function test_staff_with_submit_on_behalf_permission_lands_on_payment_entry_and_submits_dues_and_historical_balances_without_auto_approval(): void
    {
        Storage::fake('payment_proofs');

        $staff = User::factory()->create([
            'email' => SyntheticFixtureSeeder::STAFF_PAYMENT_SUBMITTER_EMAIL,
            'password' => SyntheticFixtureSeeder::DEFAULT_PASSWORD,
            'member_id' => null,
        ]);
        $staff->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $this->post('/login', [
            'email' => SyntheticFixtureSeeder::STAFF_PAYMENT_SUBMITTER_EMAIL,
            'password' => SyntheticFixtureSeeder::DEFAULT_PASSWORD,
        ])->assertRedirect('/staff/finance/payment-submissions');

        $member = Member::factory()->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
        ]);

        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);
        $schedule = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues FY 2025-2026',
            'fiscal_year_id' => $fy->id,
            'nominal_total' => '2900.00',
        ]);
        $balanceDefinition = BalanceDefinition::factory()->create(['title' => 'Pre-2024 Dues Arrears']);

        $dues = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'fee_schedule_id' => $schedule->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'original_schedule_snapshot' => [
                'feeScheduleId' => (string) $schedule->id,
                'name' => 'Regular Annual Dues FY 2025-2026',
                'description' => null,
                'kind' => 'annual_dues',
                'fiscalYearId' => (string) $fy->id,
                'fiscalYearLabel' => 'FY 2025-2026',
                'membershipClassificationId' => null,
                'membershipClassificationName' => null,
                'nominalTotal' => '2900.00',
            ],
            'status' => ObligationStatus::Active,
        ]);

        $balance = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1250.35',
            'amount_owed' => '1250.35',
            'covered_period_label' => 'Pre-2024 Paper Ledger',
            'status' => ObligationStatus::Active,
        ]);

        $this->actingAs($staff)
            ->get("/staff/finance/payment-submissions?member={$member->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/payment-submissions/index')
                ->where('auth.account.canSubmitPaymentsOnBehalf', true)
                ->where('auth.account.canVerifyPayments', false)
                ->where('auth.account.canBrowseRoster', false)
                ->where('selectedMember.member.id', (string) $member->id)
                ->has('selectedMember.groups', 2)
            );

        $this->actingAs($staff)
            ->from("/staff/finance/payment-submissions?member={$member->id}")
            ->post("/staff/finance/members/{$member->id}/payment-submissions", [
                'obligation_ids' => [$dues->id],
                'submitted_amount' => '2900.00',
                'transfer_date' => '2026-06-14',
                'proof_file' => $this->validPdfUpload('staff-dues-proof.pdf'),
            ])
            ->assertRedirect("/staff/finance/payment-submissions?member={$member->id}")
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Payment proof has been submitted on behalf of the member for review.');

        $this->actingAs($staff)
            ->from("/staff/finance/payment-submissions?member={$member->id}")
            ->post("/staff/finance/members/{$member->id}/payment-submissions", [
                'obligation_ids' => [$balance->id],
                'submitted_amount' => '1250.35',
                'proof_file' => $this->validPdfUpload('staff-balance-proof.pdf'),
            ])
            ->assertRedirect("/staff/finance/payment-submissions?member={$member->id}")
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Payment proof has been submitted on behalf of the member for review.');

        $submissions = PaymentSubmission::query()
            ->with(['currentAttempt', 'obligationLinks'])
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $submissions);
        $this->assertSame(0, ConfirmedPayment::query()->count());
        $this->assertSame(0, PaymentAllocation::query()->count());

        $duesSubmission = $submissions[0];
        $this->assertSame($member->id, $duesSubmission->member_id);
        $this->assertSame($staff->id, $duesSubmission->created_by_user_id);
        $this->assertSame(PaymentSubmitterRole::StaffOnBehalf, $duesSubmission->submitted_by_role);
        $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $duesSubmission->status);
        $this->assertSame('2900.00', $duesSubmission->submitted_amount->toDecimalString());
        $this->assertSame('2026-06-14', $duesSubmission->transfer_date?->toDateString());
        $duesAttempt = $duesSubmission->currentAttempt;
        $this->assertInstanceOf(PaymentReviewAttempt::class, $duesAttempt);
        $this->assertSame($staff->id, $duesAttempt->submitted_by_user_id);
        $this->assertSame(PaymentSubmitterRole::StaffOnBehalf, $duesAttempt->submitted_by_role);
        $this->assertNotNull($duesAttempt->submitted_at);
        $this->assertSame('2026-06-14', $duesAttempt->transfer_date?->toDateString());
        $this->assertSame(PaymentReviewDecision::Pending, $duesAttempt->decision);
        Storage::disk('payment_proofs')->assertExists((string) $duesAttempt->proof_storage_key);

        $balanceSubmission = $submissions[1];
        $this->assertSame($member->id, $balanceSubmission->member_id);
        $this->assertSame($staff->id, $balanceSubmission->created_by_user_id);
        $this->assertSame(PaymentSubmitterRole::StaffOnBehalf, $balanceSubmission->submitted_by_role);
        $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $balanceSubmission->status);
        $this->assertSame('1250.35', $balanceSubmission->submitted_amount->toDecimalString());
        $this->assertNull($balanceSubmission->transfer_date);
        $balanceAttempt = $balanceSubmission->currentAttempt;
        $this->assertInstanceOf(PaymentReviewAttempt::class, $balanceAttempt);
        $this->assertSame($staff->id, $balanceAttempt->submitted_by_user_id);
        $this->assertSame(PaymentSubmitterRole::StaffOnBehalf, $balanceAttempt->submitted_by_role);
        $this->assertNotNull($balanceAttempt->submitted_at);
        $this->assertNull($balanceAttempt->transfer_date);
        $this->assertSame(PaymentReviewDecision::Pending, $balanceAttempt->decision);
        $this->assertSame('historical_balance', $balanceAttempt->claimed_obligations_snapshot[0]['obligationKind']);
        Storage::disk('payment_proofs')->assertExists((string) $balanceAttempt->proof_storage_key);

        $this->actingAs($staff)
            ->from("/staff/finance/payment-submissions?member={$member->id}")
            ->post("/staff/finance/members/{$member->id}/payment-submissions", [
                'obligation_ids' => [$balance->id],
                'submitted_amount' => '1250.35',
                'proof_file' => $this->validPdfUpload('competing-balance.pdf'),
            ])
            ->assertRedirect("/staff/finance/payment-submissions?member={$member->id}")
            ->assertSessionHasErrors('obligation_ids');

        $this->assertCount(2, Storage::disk('payment_proofs')->allFiles());
    }

    public function test_staff_with_submit_on_behalf_can_replace_declined_submission_with_explicit_operator_attribution_and_verifier_can_confirm(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();

        $staffSubmitter = User::factory()->create(['member_id' => null]);
        $staffSubmitter->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Historical Arrears']);
        $balance = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1250.35',
            'amount_owed' => '1250.35',
            'status' => ObligationStatus::Active,
        ]);

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$balance->id],
                'submitted_amount' => '1000.00',
                'transfer_date' => '2026-06-11',
                'proof_file' => UploadedFile::fake()->createWithContent(
                    'member-attempt-1.pdf',
                    "%PDF-1.4\n%member-shortfall\n%%EOF\n",
                ),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();

        $submission = PaymentSubmission::query()->firstOrFail();
        $attempt1 = $submission->currentAttempt()->firstOrFail();

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/decline", [
                'payment_review_attempt_id' => $attempt1->id,
                'decline_reason' => PaymentDeclineReason::InsufficientAmount->value,
                'decision_notes' => 'Short by PHP 250.35.',
            ])
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHasNoErrors();

        $this->actingAs($staffSubmitter)
            ->from("/staff/finance/payment-submissions?member={$member->id}")
            ->post("/staff/finance/payment-submissions/{$submission->id}/replace", [
                'obligation_ids' => [$balance->id],
                'submitted_amount' => '1250.35',
                'transfer_date' => '2026-06-20',
                'proof_file' => UploadedFile::fake()->createWithContent(
                    'staff-replacement-attempt-2.pdf',
                    "%PDF-1.4\n%staff-replacement-proof\n%%EOF\n",
                ),
            ])
            ->assertRedirect("/staff/finance/payment-submissions?member={$member->id}")
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Replacement payment proof has been submitted on behalf of the member for review.');

        $attempt1->refresh();
        $attempt2 = $submission->fresh()?->currentAttempt()->firstOrFail();

        $this->assertFalse($attempt1->is_current);
        $this->assertSame($memberUser->id, $attempt1->submitted_by_user_id);
        $this->assertSame(PaymentSubmitterRole::Member, $attempt1->submitted_by_role);
        $this->assertSame('1000.00', $attempt1->submitted_amount->toDecimalString());
        $this->assertSame(PaymentReviewDecision::Declined, $attempt1->decision);

        $this->assertTrue($attempt2->is_current);
        $this->assertSame(2, $attempt2->attempt_number);
        $this->assertSame($attempt1->id, $attempt2->previous_attempt_id);
        $this->assertSame($staffSubmitter->id, $attempt2->submitted_by_user_id);
        $this->assertSame(PaymentSubmitterRole::StaffOnBehalf, $attempt2->submitted_by_role);
        $this->assertSame('1250.35', $attempt2->submitted_amount->toDecimalString());
        $this->assertSame('2026-06-20', $attempt2->transfer_date?->toDateString());
        $this->assertSame(PaymentReviewDecision::Pending, $attempt2->decision);

        $this->actingAs($verifier)
            ->get("/staff/finance/verifications/{$submission->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/verifications/show')
                ->where('submission.submittedByRole', 'staff_on_behalf')
                ->where('submission.currentAttempt.attemptNumber', 2)
                ->where('submission.currentAttempt.submittedByEmail', $staffSubmitter->email)
                ->has('submission.attempts', 2)
                ->where('submission.attempts.0.attemptNumber', 1)
                ->where('submission.attempts.0.decision', 'declined')
                ->where('submission.attempts.1.attemptNumber', 2)
                ->where('submission.attempts.1.previousAttemptId', (string) $attempt1->id)
                ->where('submission.attempts.1.replacesAttemptNumber', 1)
            );

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/confirm", [
                'payment_review_attempt_id' => $attempt2->id,
                'allocations' => [
                    ['obligation_id' => $balance->id, 'allocated_amount' => '1250.35'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHasNoErrors();

        $this->assertSame(PaymentSubmissionStatus::Confirmed, $submission->fresh()?->status);
        $this->assertSame(1, ConfirmedPayment::query()->count());
        $this->assertSame(1, PaymentAllocation::query()->count());
    }

    public function test_staff_on_behalf_db_failure_cleans_up_new_private_proof_file(): void
    {
        Storage::fake('payment_proofs');

        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $member = Member::factory()->create();
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'amount_owed' => '2900.00',
            'original_amount_owed' => '2900.00',
        ]);

        PaymentReviewAttempt::creating(static function (): never {
            throw new RuntimeException('Simulated staff-on-behalf DB failure.');
        });

        try {
            $this->actingAs($staff)
                ->withoutExceptionHandling()
                ->post("/staff/finance/members/{$member->id}/payment-submissions", [
                    'obligation_ids' => [$obligation->id],
                    'submitted_amount' => '2900.00',
                    'proof_file' => $this->validPdfUpload('staff-rollback.pdf'),
                ]);

            $this->fail('Expected simulated DB failure to propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated staff-on-behalf DB failure.', $exception->getMessage());
        } finally {
            PaymentReviewAttempt::flushEventListeners();
        }

        $this->assertSame(0, PaymentSubmission::query()->count());
        $this->assertSame(0, PaymentReviewAttempt::query()->count());
        $this->assertSame([], Storage::disk('payment_proofs')->allFiles());
    }

    private function validPdfUpload(string $filename): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $filename,
            "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n",
        );
    }
}
