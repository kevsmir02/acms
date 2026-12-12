<?php

namespace Tests\Feature;

use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MemberObligationsViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_unlinked_users_cannot_access_member_obligations(): void
    {
        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
        ]);
        $balanceDefinition = BalanceDefinition::factory()->create([
            'title' => 'Confidential Arrears 2023',
        ]);

        Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '3456.78',
            'amount_owed' => '3456.78',
            'covered_period_label' => 'FY 2022-2023 Secret Ledger',
        ]);

        $guestResponse = $this->get('/obligations');
        $guestResponse->assertRedirect('/login');
        $guestResponse->assertDontSee('3456.78');
        $guestResponse->assertDontSee('Confidential Arrears 2023');

        $outsider = User::factory()->create(['member_id' => null]);
        $outsiderResponse = $this->actingAs($outsider)->get('/obligations');
        $outsiderResponse->assertForbidden();
        $outsiderResponse->assertDontSee('3456.78');

        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::BrowseRoster);
        $staff->grantPermission(Permission::ManageFinanceAssessments);
        $staffResponse = $this->actingAs($staff)->get('/obligations');
        $staffResponse->assertForbidden();
        $staffResponse->assertDontSee('3456.78');
    }

    public function test_authenticated_member_views_grouped_active_obligations_with_authoritative_statuses_excluding_voided_and_peer_records(): void
    {
        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
        ]);
        $user = User::factory()->forMember($member)->create();

        $peer = Member::factory()->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
        ]);

        $fy2024 = FiscalYear::factory()->forStartYear(2024)->create(['label' => 'FY 2024-2025']);
        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $schedule2024 = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues FY 2024-2025',
            'fiscal_year_id' => $fy2024->id,
            'nominal_total' => '2500.00',
        ]);
        $schedule2025 = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues FY 2025-2026',
            'fiscal_year_id' => $fy2025->id,
            'nominal_total' => '2900.00',
        ]);
        $voidedSchedule = FeeSchedule::factory()->create([
            'name' => 'Voided Special Assessment',
            'fiscal_year_id' => $fy2025->id,
            'nominal_total' => '777.77',
        ]);
        $balanceDefA = BalanceDefinition::factory()->create(['title' => 'Pre-2024 Dues Arrears']);
        $balanceDefB = BalanceDefinition::factory()->create(['title' => 'Pre-2023 Induction Balance']);

        $paidDues = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'fee_schedule_id' => $schedule2024->id,
            'original_amount_owed' => '2500.00',
            'amount_owed' => '2500.00',
            'original_schedule_snapshot' => [
                'feeScheduleId' => (string) $schedule2024->id,
                'name' => 'Regular Annual Dues FY 2024-2025',
                'description' => null,
                'kind' => 'annual_dues',
                'fiscalYearId' => (string) $fy2024->id,
                'fiscalYearLabel' => 'FY 2024-2025',
                'membershipClassificationId' => null,
                'membershipClassificationName' => null,
                'nominalTotal' => '2500.00',
            ],
            'status' => ObligationStatus::Active,
        ]);

        $awaitingDues = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'fee_schedule_id' => $schedule2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'original_schedule_snapshot' => [
                'feeScheduleId' => (string) $schedule2025->id,
                'name' => 'Regular Annual Dues FY 2025-2026',
                'description' => null,
                'kind' => 'annual_dues',
                'fiscalYearId' => (string) $fy2025->id,
                'fiscalYearLabel' => 'FY 2025-2026',
                'membershipClassificationId' => null,
                'membershipClassificationName' => null,
                'nominalTotal' => '2900.00',
            ],
            'status' => ObligationStatus::Active,
        ]);

        Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::SpecialAssessment,
            'fiscal_year_id' => $fy2025->id,
            'fee_schedule_id' => $voidedSchedule->id,
            'original_amount_owed' => '777.77',
            'amount_owed' => '777.77',
            'status' => ObligationStatus::Voided,
            'voided_at' => now()->utc(),
        ]);

        $declinedBalance = Obligation::factory()->historicalBalance($balanceDefA)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1200.50',
            'amount_owed' => '1200.50',
            'covered_period_label' => 'Pre-2024 Paper Ledger',
            'status' => ObligationStatus::Active,
        ]);

        $unpaidBalance = Obligation::factory()->historicalBalance($balanceDefB)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '850.25',
            'amount_owed' => '850.25',
            'covered_period_label' => 'Pre-2023 Archive',
            'status' => ObligationStatus::Active,
        ]);

        Obligation::factory()->historicalBalance($balanceDefA)->create([
            'member_id' => $peer->id,
            'original_amount_owed' => '9999.99',
            'amount_owed' => '9999.99',
            'covered_period_label' => 'Peer Member Private Period',
            'status' => ObligationStatus::Active,
        ]);

        $confirmedSubmission = PaymentSubmission::factory()->confirmed()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $user->id,
            'submitted_amount' => '2500.00',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $confirmedSubmission->id,
            'obligation_id' => $paidDues->id,
        ]);
        PaymentReviewAttempt::factory()->approved()->create([
            'payment_submission_id' => $confirmedSubmission->id,
            'submitted_by_user_id' => $user->id,
            'submitted_amount' => '2500.00',
            'claimed_obligations_snapshot' => [[
                'obligationId' => (string) $paidDues->id,
                'title' => 'Regular Annual Dues FY 2024-2025',
                'obligationKind' => 'annual_dues',
                'fiscalYearLabel' => 'FY 2024-2025',
                'coveredPeriodLabel' => null,
                'amountOwed' => '2500.00',
            ]],
        ]);

        $awaitingSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $user->id,
            'submitted_amount' => '2900.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $awaitingSubmission->id,
            'obligation_id' => $awaitingDues->id,
        ]);
        $awaitingAttempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $awaitingSubmission->id,
            'submitted_by_user_id' => $user->id,
            'submitted_amount' => '2900.00',
            'decision' => PaymentReviewDecision::Pending,
            'claimed_obligations_snapshot' => [[
                'obligationId' => (string) $awaitingDues->id,
                'title' => 'Regular Annual Dues FY 2025-2026',
                'obligationKind' => 'annual_dues',
                'fiscalYearLabel' => 'FY 2025-2026',
                'coveredPeriodLabel' => null,
                'amountOwed' => '2900.00',
            ]],
        ]);

        $declinedSubmission = PaymentSubmission::factory()->declined()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $user->id,
            'submitted_amount' => '1200.50',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $declinedSubmission->id,
            'obligation_id' => $declinedBalance->id,
        ]);
        PaymentReviewAttempt::factory()
            ->declined(PaymentDeclineReason::UnreadableOrWrongProof, 'Blurry image; please re-upload.')
            ->create([
                'payment_submission_id' => $declinedSubmission->id,
                'submitted_by_user_id' => $user->id,
                'submitted_amount' => '1200.50',
                'claimed_obligations_snapshot' => [[
                    'obligationId' => (string) $declinedBalance->id,
                    'title' => 'Pre-2024 Dues Arrears',
                    'obligationKind' => 'historical_balance',
                    'fiscalYearLabel' => null,
                    'coveredPeriodLabel' => 'Pre-2024 Paper Ledger',
                    'amountOwed' => '1200.50',
                ]],
            ]);

        $response = $this->actingAs($user)->get('/obligations');

        $response
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/obligations')
                ->where('member.id', (string) $member->id)
                ->where('summary.totalActiveCount', 4)
                ->where('summary.unpaidCount', 1)
                ->where('summary.awaitingReviewCount', 1)
                ->where('summary.declinedCount', 1)
                ->where('summary.paidCount', 1)
                ->where('summary.totalUnpaidAmount', '2050.75')
                ->has('groups', 4)
                ->where('groups.0.groupLabel', 'FY 2025-2026')
                ->where('groups.0.obligations.0.id', (string) $awaitingDues->id)
                ->where('groups.0.obligations.0.amountOwed', '2900.00')
                ->where('groups.0.obligations.0.displayStatus', 'awaiting_review')
                ->where('groups.0.obligations.0.displayStatusLabel', 'Awaiting Review')
                ->where('groups.0.obligations.0.canSelectForSubmission', false)
                ->where('groups.0.obligations.0.latestSubmission.attemptId', (string) $awaitingAttempt->id)
                ->where('groups.1.groupLabel', 'FY 2024-2025')
                ->where('groups.1.obligations.0.id', (string) $paidDues->id)
                ->where('groups.1.obligations.0.displayStatus', 'paid')
                ->where('groups.1.obligations.0.displayStatusLabel', 'Paid')
                ->where('groups.1.obligations.0.canSelectForSubmission', false)
                ->where('groups.2.groupLabel', 'Pre-2023 Archive')
                ->where('groups.2.obligations.0.id', (string) $unpaidBalance->id)
                ->where('groups.2.obligations.0.displayStatus', 'unpaid')
                ->where('groups.2.obligations.0.displayStatusLabel', 'Unpaid')
                ->where('groups.2.obligations.0.canSelectForSubmission', true)
                ->where('groups.3.groupLabel', 'Pre-2024 Paper Ledger')
                ->where('groups.3.obligations.0.id', (string) $declinedBalance->id)
                ->where('groups.3.obligations.0.displayStatus', 'declined')
                ->where('groups.3.obligations.0.displayStatusLabel', 'Declined')
                ->where('groups.3.obligations.0.canSelectForSubmission', true)
                ->where('groups.3.obligations.0.latestSubmission.declineReason', 'unreadable_or_wrong_proof')
                ->where('groups.3.obligations.0.latestSubmission.decisionNotes', 'Blurry image; please re-upload.')
                ->has('submissions', 3)
            );

        $response->assertDontSee('777.77');
        $response->assertDontSee('Voided Special Assessment');
        $response->assertDontSee('9999.99');
        $response->assertDontSee('Peer Member Private Period');
    }

    public function test_member_obligations_lookup_uses_explicit_account_link_not_numeric_user_id(): void
    {
        DB::statement("SELECT setval(pg_get_serial_sequence('members', 'id'), 700, false)");
        DB::statement("SELECT setval(pg_get_serial_sequence('users', 'id'), 700, false)");

        $decoyMember = Member::factory()->create();
        $targetMember = Member::factory()->create();
        $user = User::factory()->forMember($targetMember)->create();

        $this->assertSame($decoyMember->id, $user->id);
        $this->assertNotSame($targetMember->id, $user->id);

        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Target Ledger Item']);

        Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $decoyMember->id,
            'original_amount_owed' => '4444.44',
            'amount_owed' => '4444.44',
            'covered_period_label' => 'Decoy Ledger',
        ]);

        Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $targetMember->id,
            'original_amount_owed' => '1111.11',
            'amount_owed' => '1111.11',
            'covered_period_label' => 'Target Ledger',
        ]);

        $response = $this->actingAs($user)->get('/obligations');

        $response
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/obligations')
                ->where('member.id', (string) $targetMember->id)
                ->where('summary.totalActiveCount', 1)
                ->where('groups.0.obligations.0.amountOwed', '1111.11')
            );

        $response->assertDontSee('4444.44');
        $response->assertDontSee('Decoy Ledger');
    }

    public function test_multiple_concurrent_declined_submissions_preserve_distinct_feedback_periods_and_replaceability(): void
    {
        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
        ]);
        $user = User::factory()->forMember($member)->create();

        $fy2024 = FiscalYear::factory()->forStartYear(2024)->create(['label' => 'FY 2024-2025']);
        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $schedule2024 = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues FY 2024-2025',
            'fiscal_year_id' => $fy2024->id,
            'nominal_total' => '2500.00',
        ]);
        $schedule2025 = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues FY 2025-2026',
            'fiscal_year_id' => $fy2025->id,
            'nominal_total' => '2900.00',
        ]);
        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Pre-2024 Dues Arrears']);

        $dues2024 = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'fee_schedule_id' => $schedule2024->id,
            'original_amount_owed' => '2500.00',
            'amount_owed' => '2500.00',
            'original_schedule_snapshot' => [
                'feeScheduleId' => (string) $schedule2024->id,
                'name' => 'Regular Annual Dues FY 2024-2025',
                'description' => null,
                'kind' => 'annual_dues',
                'fiscalYearId' => (string) $fy2024->id,
                'fiscalYearLabel' => 'FY 2024-2025',
                'membershipClassificationId' => null,
                'membershipClassificationName' => null,
                'nominalTotal' => '2500.00',
            ],
            'status' => ObligationStatus::Active,
        ]);

        $dues2025 = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'fee_schedule_id' => $schedule2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'original_schedule_snapshot' => [
                'feeScheduleId' => (string) $schedule2025->id,
                'name' => 'Regular Annual Dues FY 2025-2026',
                'description' => null,
                'kind' => 'annual_dues',
                'fiscalYearId' => (string) $fy2025->id,
                'fiscalYearLabel' => 'FY 2025-2026',
                'membershipClassificationId' => null,
                'membershipClassificationName' => null,
                'nominalTotal' => '2900.00',
            ],
            'status' => ObligationStatus::Active,
        ]);

        $awaitingBalance = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '950.00',
            'amount_owed' => '950.00',
            'covered_period_label' => 'Pre-2024 Paper Ledger',
            'status' => ObligationStatus::Active,
        ]);

        $firstDeclinedSubmission = PaymentSubmission::factory()->declined()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $user->id,
            'submitted_amount' => '2400.00',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $firstDeclinedSubmission->id,
            'obligation_id' => $dues2024->id,
        ]);
        PaymentReviewAttempt::factory()
            ->declined(PaymentDeclineReason::InsufficientAmount, 'Short by PHP 100.00 for FY 2024-2025.')
            ->create([
                'payment_submission_id' => $firstDeclinedSubmission->id,
                'submitted_by_user_id' => $user->id,
                'submitted_amount' => '2400.00',
                'claimed_obligations_snapshot' => [[
                    'obligationId' => (string) $dues2024->id,
                    'title' => 'Regular Annual Dues FY 2024-2025',
                    'obligationKind' => 'annual_dues',
                    'fiscalYearLabel' => 'FY 2024-2025',
                    'coveredPeriodLabel' => null,
                    'amountOwed' => '2500.00',
                ]],
            ]);

        $secondDeclinedSubmission = PaymentSubmission::factory()->declined()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $user->id,
            'submitted_amount' => '2900.00',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $secondDeclinedSubmission->id,
            'obligation_id' => $dues2025->id,
        ]);
        PaymentReviewAttempt::factory()
            ->declined(PaymentDeclineReason::UnreadableOrWrongProof, 'Receipt scan for FY 2025-2026 is cropped.')
            ->create([
                'payment_submission_id' => $secondDeclinedSubmission->id,
                'submitted_by_user_id' => $user->id,
                'submitted_amount' => '2900.00',
                'claimed_obligations_snapshot' => [[
                    'obligationId' => (string) $dues2025->id,
                    'title' => 'Regular Annual Dues FY 2025-2026',
                    'obligationKind' => 'annual_dues',
                    'fiscalYearLabel' => 'FY 2025-2026',
                    'coveredPeriodLabel' => null,
                    'amountOwed' => '2900.00',
                ]],
            ]);

        $awaitingSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $user->id,
            'submitted_amount' => '950.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $awaitingSubmission->id,
            'obligation_id' => $awaitingBalance->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $awaitingSubmission->id,
            'submitted_by_user_id' => $user->id,
            'submitted_amount' => '950.00',
            'decision' => PaymentReviewDecision::Pending,
            'claimed_obligations_snapshot' => [[
                'obligationId' => (string) $awaitingBalance->id,
                'title' => 'Pre-2024 Dues Arrears',
                'obligationKind' => 'historical_balance',
                'fiscalYearLabel' => null,
                'coveredPeriodLabel' => 'Pre-2024 Paper Ledger',
                'amountOwed' => '950.00',
            ]],
        ]);

        $response = $this->actingAs($user)->get('/obligations');

        $response
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/obligations')
                ->where('summary.declinedCount', 2)
                ->where('summary.awaitingReviewCount', 1)
                ->where('groups.0.obligations.0.displayStatus', 'declined')
                ->where('groups.0.obligations.0.canSelectForSubmission', true)
                ->where('groups.1.obligations.0.displayStatus', 'declined')
                ->where('groups.1.obligations.0.canSelectForSubmission', true)
                ->where('groups.2.obligations.0.displayStatus', 'awaiting_review')
                ->where('groups.2.obligations.0.canSelectForSubmission', false)
                ->has('submissions', 3)
                ->where('submissions.0.submissionId', (string) $awaitingSubmission->id)
                ->where('submissions.0.status', 'awaiting_review')
                ->where('submissions.0.canReplace', false)
                ->where('submissions.1.submissionId', (string) $secondDeclinedSubmission->id)
                ->where('submissions.1.status', 'declined')
                ->where('submissions.1.canReplace', true)
                ->where('submissions.1.declineReason', 'unreadable_or_wrong_proof')
                ->where('submissions.1.decisionNotes', 'Receipt scan for FY 2025-2026 is cropped.')
                ->where('submissions.1.claimedObligations.0.fiscalYearLabel', 'FY 2025-2026')
                ->where('submissions.1.coveredObligationIds', [(string) $dues2025->id])
                ->where('submissions.2.submissionId', (string) $firstDeclinedSubmission->id)
                ->where('submissions.2.status', 'declined')
                ->where('submissions.2.canReplace', true)
                ->where('submissions.2.declineReason', 'insufficient_amount')
                ->where('submissions.2.decisionNotes', 'Short by PHP 100.00 for FY 2024-2025.')
                ->where('submissions.2.claimedObligations.0.fiscalYearLabel', 'FY 2024-2025')
                ->where('submissions.2.coveredObligationIds', [(string) $dues2024->id])
            );
    }

    public function test_dual_role_account_accesses_member_portal_while_preserving_staff_and_member_only_boundaries(): void
    {
        $memberOnlyRecord = Member::factory()->create();
        $memberOnly = User::factory()->forMember($memberOnlyRecord)->create();

        $this->actingAs($memberOnly)->get('/obligations')->assertOk();
        $this->actingAs($memberOnly)->get('/profile')->assertOk();
        $this->actingAs($memberOnly)->get('/staff/members')->assertForbidden();
        $this->actingAs($memberOnly)->get('/staff/finance/verifications')->assertForbidden();

        $dualRoleMember = Member::factory()->create();
        $dualRoleUser = User::factory()->forMember($dualRoleMember)->create();
        $dualRoleUser->grantPermission(Permission::VerifyPayments);

        $this->assertSame('staff.finance.verifications.index', $dualRoleUser->permittedHomeRouteName());

        $this->actingAs($dualRoleUser)
            ->get('/obligations')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/obligations')
                ->where('auth.account.hasMemberProfile', true)
                ->where('auth.account.canVerifyPayments', true)
                ->where('auth.account.canBrowseRoster', false)
            );

        $this->actingAs($dualRoleUser)
            ->get('/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/profile')
                ->where('auth.account.hasMemberProfile', true)
                ->where('auth.account.canVerifyPayments', true)
            );

        $this->actingAs($dualRoleUser)->get('/staff/finance/verifications')->assertOk();
        $this->actingAs($dualRoleUser)->get('/staff/members')->assertForbidden();
    }
}
