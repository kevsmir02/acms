<?php

namespace Tests\Feature;

use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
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
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Checkpoint3QueueAndAssessmentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_verification_queue_supports_deterministic_pagination_search_variance_and_multi_year_filters_with_full_tab_counts(): void
    {
        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $memberA = Member::factory()->create([
            'first_name' => 'Amalia',
            'last_name' => 'Dela Cruz',
            'pma_number' => 'PMA-Q3-001',
            'prc_number' => 'PRC-SECRET-9991',
        ]);
        $memberB = Member::factory()->create([
            'first_name' => 'Benigno',
            'last_name' => 'Soriano',
            'pma_number' => 'PMA-Q3-002',
            'prc_number' => 'PRC-SECRET-9992',
        ]);
        $memberUserA = User::factory()->forMember($memberA)->create();
        $memberUserB = User::factory()->forMember($memberB)->create();

        $fy2024 = FiscalYear::factory()->forStartYear(2024)->create(['label' => 'FY 2024-2025']);
        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        Obligation::factory()->create([
            'member_id' => $memberA->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'original_amount_owed' => '2500.00',
            'amount_owed' => '2500.00',
            'status' => ObligationStatus::Active,
        ]);

        $createdIds = [];

        for ($i = 1; $i <= 27; $i++) {
            $targetMember = $i === 1 ? $memberA : $memberB;
            $targetUser = $i === 1 ? $memberUserA : $memberUserB;
            $obligation = Obligation::factory()->create([
                'member_id' => $targetMember->id,
                'obligation_kind' => ObligationKind::AnnualDues,
                'fiscal_year_id' => $fy2025->id,
                'original_amount_owed' => '2900.00',
                'amount_owed' => '2900.00',
                'status' => ObligationStatus::Active,
            ]);

            $submittedAmount = match ($i) {
                2 => '2000.00',
                3 => '3200.00',
                default => '2900.00',
            };

            $submission = PaymentSubmission::factory()->create([
                'member_id' => $targetMember->id,
                'created_by_user_id' => $targetUser->id,
                'submitted_amount' => $submittedAmount,
                'status' => PaymentSubmissionStatus::AwaitingReview,
                'created_at' => now()->subMinutes(60 - $i),
            ]);
            PaymentSubmissionObligation::query()->create([
                'payment_submission_id' => $submission->id,
                'obligation_id' => $obligation->id,
            ]);
            PaymentReviewAttempt::factory()->create([
                'payment_submission_id' => $submission->id,
                'submitted_by_user_id' => $targetUser->id,
                'submitted_amount' => $submittedAmount,
                'decision' => PaymentReviewDecision::Pending,
            ]);

            $createdIds[] = $submission->id;
        }

        $confirmedObligation = Obligation::factory()->create([
            'member_id' => $memberA->id,
            'obligation_kind' => ObligationKind::SpecialAssessment,
            'original_amount_owed' => '1500.00',
            'amount_owed' => '1500.00',
            'status' => ObligationStatus::Active,
        ]);
        $confirmedSubmission = PaymentSubmission::factory()->create([
            'member_id' => $memberA->id,
            'created_by_user_id' => $memberUserA->id,
            'submitted_amount' => '1500.00',
            'status' => PaymentSubmissionStatus::Confirmed,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $confirmedSubmission->id,
            'obligation_id' => $confirmedObligation->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $confirmedSubmission->id,
            'submitted_by_user_id' => $memberUserA->id,
            'submitted_amount' => '1500.00',
            'decision' => PaymentReviewDecision::Approved,
        ]);

        $this->actingAs($verifier)
            ->get('/staff/finance/verifications')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/verifications/index')
                ->where('pagination.currentPage', 1)
                ->where('pagination.lastPage', 2)
                ->where('pagination.total', 27)
                ->where('pagination.from', 1)
                ->where('pagination.to', 25)
                ->where('counts.awaitingReview', 27)
                ->where('counts.confirmed', 1)
                ->where('counts.all', 28)
                ->has('submissions', 25)
                ->where('submissions.0.id', (string) $createdIds[0])
            );

        $this->actingAs($verifier)
            ->get('/staff/finance/verifications?page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('pagination.currentPage', 2)
                ->where('pagination.total', 27)
                ->where('counts.awaitingReview', 27)
                ->where('counts.confirmed', 1)
                ->has('submissions', 2)
                ->where('submissions.0.id', (string) $createdIds[25])
                ->where('submissions.1.id', (string) $createdIds[26])
            );

        $this->actingAs($verifier)
            ->get('/staff/finance/verifications?search=PMA-Q3-001')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.search', 'PMA-Q3-001')
                ->where('counts.awaitingReview', 1)
                ->where('counts.confirmed', 1)
                ->where('counts.all', 2)
                ->has('submissions', 1)
                ->where('submissions.0.id', (string) $createdIds[0])
            );

        $this->actingAs($verifier)
            ->get('/staff/finance/verifications?search=PRC-SECRET-9991')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('counts.awaitingReview', 0)
                ->has('submissions', 0)
            );

        $this->actingAs($verifier)
            ->get('/staff/finance/verifications?search='.urlencode('#'.$createdIds[1]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('submissions', 1)
                ->where('submissions.0.id', (string) $createdIds[1])
            );

        $this->actingAs($verifier)
            ->get('/staff/finance/verifications?review_flag=shortfall')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.reviewFlag', 'shortfall')
                ->where('counts.awaitingReview', 1)
                ->has('submissions', 1)
                ->where('submissions.0.id', (string) $createdIds[1])
                ->where('submissions.0.varianceState', 'shortfall')
            );

        $this->actingAs($verifier)
            ->get('/staff/finance/verifications?review_flag=variance')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('counts.awaitingReview', 2)
                ->has('submissions', 2)
            );

        $this->actingAs($verifier)
            ->get('/staff/finance/verifications?review_flag=multi_year_arrears')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.reviewFlag', 'multi_year_arrears')
                ->where('counts.awaitingReview', 1)
                ->has('submissions', 1)
                ->where('submissions.0.id', (string) $createdIds[0])
                ->where('submissions.0.isSingleYearSettlementAcrossMultiYearArrears', true)
            );

        $this->actingAs($verifier)
            ->get('/staff/finance/verifications/'.$createdIds[1].'?status=all&search=Soriano&review_flag=shortfall&page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/verifications/show')
                ->where('queueContext.returnStatus', 'all')
                ->where('queueContext.returnQuery.status', 'all')
                ->where('queueContext.returnQuery.search', 'Soriano')
                ->where('queueContext.returnQuery.review_flag', 'shortfall')
                ->where('queueContext.returnQuery.page', '2')
            );
    }

    public function test_assessments_register_supports_pagination_search_full_filtered_summary_and_prc_gating(): void
    {
        $financeOnly = User::factory()->create(['member_id' => null]);
        $financeOnly->grantPermission(Permission::ManageFinanceAssessments);

        $rosterAndFinance = User::factory()->create(['member_id' => null]);
        $rosterAndFinance->grantPermission(Permission::ManageFinanceAssessments);
        $rosterAndFinance->grantPermission(Permission::BrowseRoster);

        $member = Member::factory()->create([
            'first_name' => 'Carmela',
            'last_name' => 'Villanueva',
            'pma_number' => 'PMA-A3-100',
            'prc_number' => 'PRC-A3-7777',
        ]);
        $balanceDefinition = BalanceDefinition::factory()->create([
            'title' => 'Historical Chapter Ledger',
        ]);
        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);
        $schedule = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues FY 2025-2026',
            'fiscal_year_id' => $fy->id,
            'nominal_total' => '2900.00',
        ]);

        for ($i = 1; $i <= 26; $i++) {
            Obligation::factory()->historicalBalance($balanceDefinition)->create([
                'member_id' => $member->id,
                'original_amount_owed' => '100.00',
                'amount_owed' => '100.00',
                'covered_period_label' => sprintf('Legacy Ledger #%02d', $i),
                'status' => $i === 26 ? ObligationStatus::Voided : ObligationStatus::Active,
                'voided_at' => $i === 26 ? now()->subDay() : null,
                'needs_review' => $i <= 2,
                'review_flagged_at' => $i <= 2 ? now()->subHours($i) : null,
                'review_flag_reason' => $i <= 2 ? 'Classification updated after assignment.' : null,
                'assigned_at' => now()->subDays($i),
            ]);
        }

        $duesObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'fee_schedule_id' => $schedule->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'needs_review' => false,
            'assigned_at' => now(),
        ]);

        $this->actingAs($financeOnly)
            ->get('/staff/finance/assessments')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/assessments/index')
                ->where('pagination.currentPage', 1)
                ->where('pagination.lastPage', 2)
                ->where('pagination.total', 27)
                ->where('summary.totalCount', 27)
                ->where('summary.activeCount', 26)
                ->where('summary.needsReviewCount', 2)
                ->where('summary.totalActiveAmountOwed', '5400.00')
                ->where('memberOptions.0.prcNumber', null)
                ->has('obligations', 25)
            );

        $this->actingAs($financeOnly)
            ->get('/staff/finance/assessments?page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('pagination.currentPage', 2)
                ->where('pagination.total', 27)
                ->where('summary.totalCount', 27)
                ->where('summary.totalActiveAmountOwed', '5400.00')
                ->has('obligations', 2)
            );

        $this->actingAs($financeOnly)
            ->get('/staff/finance/assessments?search=Legacy+Ledger+%2305')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.search', 'Legacy Ledger #05')
                ->where('summary.totalCount', 1)
                ->where('summary.totalActiveAmountOwed', '100.00')
                ->has('obligations', 1)
            );

        $this->actingAs($rosterAndFinance)
            ->get('/staff/finance/assessments?search=PRC-A3-7777')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('summary.totalCount', 27)
                ->where('memberOptions.0.prcNumber', 'PRC-A3-7777')
            );

        $this->actingAs($financeOnly)
            ->patch(route('staff.finance.obligations.revise', $duesObligation), [
                'components' => [
                    [
                        'component_type' => 'pma_dues',
                        'label' => 'Renamed PMA National Dues',
                        'amount' => '1500.00',
                        'is_exempt' => false,
                    ],
                ],
                'reason' => 'Confirming component label editability remains preserved.',
            ])
            ->assertRedirect();

        $duesObligation->refresh();
        $this->assertSame('1500.00', $duesObligation->amount_owed->toDecimalString());
        $this->assertSame('Renamed PMA National Dues', $duesObligation->component_breakdown[0]['label'] ?? null);
    }
}
