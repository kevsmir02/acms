<?php

namespace Tests\Feature;

use App\Actions\Finance\AssignDuesAssessments;
use App\Actions\Finance\CreateFeeSchedule;
use App\Actions\Finance\ReviseUnpaidObligation;
use App\Actions\Finance\UpdateFeeSchedule;
use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\ObligationKind;
use App\Enums\ObligationProvenanceSource;
use App\Enums\ObligationStatus;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\PaymentSubmitterRole;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\ConfirmedPayment;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleComponent;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MonetaryRangeAndAggregateReportingTest extends TestCase
{
    use RefreshDatabase;

    public function test_out_of_range_individual_and_combined_component_revisions_return_validation_errors_never_500(): void
    {
        $member = Member::factory()->create();
        $fy = FiscalYear::factory()->forStartYear(2025)->create();
        $schedule = FeeSchedule::factory()->create([
            'fiscal_year_id' => $fy->id,
            'nominal_total' => '2900.00',
        ]);
        $balanceDefinition = BalanceDefinition::factory()->create(['is_active' => true]);

        $dues = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'fee_schedule_id' => $schedule->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
        ]);

        $balance = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1500.00',
            'amount_owed' => '1500.00',
        ]);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceSchedules);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/balances', [
                'member_id' => $member->id,
                'balance_definition_id' => $balanceDefinition->id,
                'amount_owed' => '10000000000.00',
                'covered_period_label' => 'Pre-2024',
                'provenance_source' => ObligationProvenanceSource::PaperRecord->value,
                'assigned_date_unknown' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('amount_owed');

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->patch("/staff/finance/obligations/{$balance->id}", [
                'amount_owed' => '10000000000.00',
                'reason' => 'Out-of-range single amount test.',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('amount_owed');

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->patch("/staff/finance/obligations/{$dues->id}", [
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '6000000000.00', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '5000000000.00', 'is_exempt' => false],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '0.00', 'is_exempt' => false],
                ],
                'reason' => 'Combined revised total exceeds NUMERIC(12,2).',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('components');

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Overflow Schedule',
                'kind' => FeeScheduleKind::AnnualDues->value,
                'fiscal_year_id' => $fy->id,
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '10000000000.00', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '0.00', 'is_exempt' => false],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '0.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasErrors('components.0.amount');
    }

    public function test_finance_actions_defensively_convert_overflow_into_validation_exception(): void
    {
        $member = Member::factory()->create();
        $fy = FiscalYear::factory()->forStartYear(2025)->create();
        $operator = User::factory()->create(['member_id' => null]);

        $schedule = FeeSchedule::factory()->create([
            'fiscal_year_id' => $fy->id,
            'membership_classification_id' => null,
            'nominal_total' => '9999999999.99',
            'is_active' => true,
        ]);

        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => '6000000000.00',
            'is_exempt' => false,
            'sort_order' => 0,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::AcmsDues,
            'label' => 'ACMS Dues',
            'amount' => '5000000000.00',
            'is_exempt' => false,
            'sort_order' => 1,
        ]);

        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'fee_schedule_id' => $schedule->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
        ]);

        try {
            app(ReviseUnpaidObligation::class)->execute($operator, $obligation, [
                'amount_owed' => null,
                'components' => [
                    ['componentType' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '6000000000.00', 'isExempt' => false, 'sortOrder' => 0],
                    ['componentType' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '5000000000.00', 'isExempt' => false, 'sortOrder' => 1],
                ],
                'reason' => 'Defensive overflow test.',
                'external_approval_reference' => null,
            ]);
            $this->fail('Expected ValidationException from ReviseUnpaidObligation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('components', $exception->errors());
        }

        try {
            app(CreateFeeSchedule::class)->execute([
                'name' => 'Direct Overflow Create',
                'description' => null,
                'kind' => FeeScheduleKind::AnnualDues,
                'fiscal_year_id' => $fy->id,
                'membership_classification_id' => null,
                'exemption_metadata' => null,
                'components' => [
                    ['component_type' => FeeScheduleComponentType::PmaDues, 'label' => 'PMA Dues', 'amount' => Money::fromDecimalString('6000000000.00'), 'is_exempt' => false],
                    ['component_type' => FeeScheduleComponentType::AcmsDues, 'label' => 'ACMS Dues', 'amount' => Money::fromDecimalString('5000000000.00'), 'is_exempt' => false],
                ],
            ]);
            $this->fail('Expected ValidationException from CreateFeeSchedule.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('components', $exception->errors());
        }

        try {
            app(UpdateFeeSchedule::class)->execute($schedule, [
                'name' => 'Direct Overflow Update',
                'description' => null,
                'kind' => FeeScheduleKind::AnnualDues,
                'fiscal_year_id' => $fy->id,
                'membership_classification_id' => null,
                'exemption_metadata' => null,
                'components' => [
                    ['component_type' => FeeScheduleComponentType::PmaDues, 'label' => 'PMA Dues', 'amount' => Money::fromDecimalString('6000000000.00'), 'is_exempt' => false],
                    ['component_type' => FeeScheduleComponentType::AcmsDues, 'label' => 'ACMS Dues', 'amount' => Money::fromDecimalString('5000000000.00'), 'is_exempt' => false],
                ],
            ]);
            $this->fail('Expected ValidationException from UpdateFeeSchedule.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('components', $exception->errors());
        }

        try {
            app(AssignDuesAssessments::class)->execute($operator, [
                'fee_schedule_id' => $schedule->id,
                'target_mode' => 'individual',
                'member_id' => $member->id,
                'member_ids' => [],
                'membership_classification_id' => null,
            ]);
            $this->fail('Expected ValidationException from AssignDuesAssessments.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('fee_schedule_id', $exception->errors());
        }
    }

    public function test_multi_obligation_confirmation_and_presenters_handle_totals_above_numeric_12_2_without_500(): void
    {
        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $balanceDefinition = BalanceDefinition::factory()->create();

        $first = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '6000000000.00',
            'amount_owed' => '6000000000.00',
            'covered_period_label' => 'Large Historical Group',
            'assigned_at' => CarbonImmutable::parse('2026-08-05 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $second = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '6000000000.00',
            'amount_owed' => '6000000000.00',
            'covered_period_label' => 'Large Historical Group',
            'assigned_at' => CarbonImmutable::parse('2026-08-06 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $thirdUnpaid = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '7000000000.00',
            'amount_owed' => '7000000000.00',
            'covered_period_label' => 'Other Historical Group',
            'assigned_at' => CarbonImmutable::parse('2026-08-07 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $fourthUnpaid = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '5000000000.00',
            'amount_owed' => '5000000000.00',
            'covered_period_label' => 'Other Historical Group',
            'assigned_at' => CarbonImmutable::parse('2026-08-08 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $submission = PaymentSubmission::query()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'status' => PaymentSubmissionStatus::AwaitingReview,
            'submitted_amount' => '9999999999.99',
            'transfer_date' => '2026-08-10',
        ]);

        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $first->id,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $second->id,
        ]);

        $attempt = PaymentReviewAttempt::query()->create([
            'payment_submission_id' => $submission->id,
            'attempt_number' => 1,
            'previous_attempt_id' => null,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'submitted_amount' => '9999999999.99',
            'transfer_date' => '2026-08-10',
            'submitted_at' => CarbonImmutable::parse('2026-08-10 04:00:00', 'UTC'),
            'submitted_date_unknown' => false,
            'decision' => PaymentReviewDecision::Pending,
            'proof_disk' => 'payment_proofs',
            'proof_storage_key' => 'synthetic/proof.pdf',
            'proof_mime_type' => 'application/pdf',
            'proof_size_bytes' => 1024,
            'proof_sha256' => str_repeat('a', 64),
            'proof_file_missing' => false,
            'claimed_obligations_snapshot' => [
                [
                    'obligationId' => (string) $first->id,
                    'title' => $balanceDefinition->title,
                    'obligationKind' => ObligationKind::HistoricalBalance->value,
                    'fiscalYearLabel' => null,
                    'coveredPeriodLabel' => 'Large Historical Group',
                    'amountOwed' => '6000000000.00',
                ],
                [
                    'obligationId' => (string) $second->id,
                    'title' => $balanceDefinition->title,
                    'obligationKind' => ObligationKind::HistoricalBalance->value,
                    'fiscalYearLabel' => null,
                    'coveredPeriodLabel' => 'Large Historical Group',
                    'amountOwed' => '6000000000.00',
                ],
            ],
        ]);

        $this->actingAs($memberUser)
            ->get('/obligations')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/obligations')
                ->where('summary.totalUnpaidAmount', '12000000000.00')
                ->where('groups.0.totalOwed', '12000000000.00')
                ->where('groups.1.totalOwed', '12000000000.00')
            );

        $this->actingAs($verifier)
            ->get('/staff/finance/verifications')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/verifications/index')
                ->where('submissions.0.claimedTotalAmount', '12000000000.00')
                ->where('submissions.0.varianceAmount', '-2000000000.01')
                ->where('submissions.0.varianceState', 'shortfall')
            );

        $this->actingAs($verifier)
            ->get("/staff/finance/verifications/{$submission->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/verifications/show')
                ->where('submission.variance.claimedTotalAmount', '12000000000.00')
                ->where('submission.variance.varianceAmount', '-2000000000.01')
                ->where('reviewAid.summary.otherUnpaidAmount', '12000000000.00')
            );

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/confirm", [
                'payment_review_attempt_id' => $attempt->id,
                'allocations' => [
                    ['obligation_id' => $first->id, 'allocated_amount' => '6000000000.00'],
                    ['obligation_id' => $second->id, 'allocated_amount' => '6000000000.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHasErrors('allocations');

        $this->assertSame(0, ConfirmedPayment::query()->count());
        $this->assertSame(2, $thirdUnpaid->id > 0 && $fourthUnpaid->id > 0 ? 2 : 0);
    }

    public function test_monthly_reports_fr01_fr02_and_fr03_accurately_aggregate_valid_rows_whose_sum_exceeds_numeric_12_2(): void
    {
        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $reporter = User::factory()->create(['member_id' => null]);
        $reporter->grantPermission(Permission::ViewFinancialReports);

        $balanceDefinition = BalanceDefinition::factory()->create();
        $inMonthUtc = CarbonImmutable::parse('2026-08-15 04:00:00', 'UTC');

        $unpaidOne = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '6000000000.00',
            'amount_owed' => '6000000000.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $inMonthUtc,
            'assigned_date_unknown' => false,
        ]);

        $unpaidTwo = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '5500000000.25',
            'amount_owed' => '5500000000.25',
            'status' => ObligationStatus::Active,
            'assigned_at' => $inMonthUtc->addHour(),
            'assigned_date_unknown' => false,
        ]);

        Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '7000000000.00',
            'amount_owed' => '7000000000.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => null,
            'assigned_date_unknown' => true,
        ]);

        Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '8000000000.00',
            'amount_owed' => '8000000000.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => null,
            'assigned_date_unknown' => true,
        ]);

        $paidOne = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '6000000000.00',
            'amount_owed' => '6000000000.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $inMonthUtc->subMonth(),
            'assigned_date_unknown' => false,
        ]);

        $paidTwo = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '6250000000.50',
            'amount_owed' => '6250000000.50',
            'status' => ObligationStatus::Active,
            'assigned_at' => $inMonthUtc->subMonth(),
            'assigned_date_unknown' => false,
        ]);

        $submission = PaymentSubmission::query()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'status' => PaymentSubmissionStatus::Declined,
            'submitted_amount' => '6000000000.00',
            'transfer_date' => '2026-08-15',
        ]);

        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $unpaidOne->id,
        ]);

        $firstAttempt = PaymentReviewAttempt::query()->create([
            'payment_submission_id' => $submission->id,
            'attempt_number' => 1,
            'previous_attempt_id' => null,
            'is_current' => false,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'submitted_amount' => '6000000000.00',
            'transfer_date' => '2026-08-15',
            'submitted_at' => $inMonthUtc,
            'submitted_date_unknown' => false,
            'proof_file_missing' => true,
            'decision' => PaymentReviewDecision::Declined,
            'decided_by_user_id' => $reporter->id,
            'decided_at' => $inMonthUtc->addMinutes(10),
            'decline_reason' => PaymentDeclineReason::MismatchOrOther,
            'claimed_obligations_snapshot' => [
                [
                    'obligationId' => (string) $unpaidOne->id,
                    'title' => $balanceDefinition->title,
                    'obligationKind' => ObligationKind::HistoricalBalance->value,
                    'fiscalYearLabel' => null,
                    'coveredPeriodLabel' => 'Pre-2024',
                    'amountOwed' => '6000000000.00',
                ],
            ],
        ]);

        PaymentReviewAttempt::query()->create([
            'payment_submission_id' => $submission->id,
            'attempt_number' => 2,
            'previous_attempt_id' => $firstAttempt->id,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'submitted_amount' => '5500000000.75',
            'transfer_date' => '2026-08-16',
            'submitted_at' => $inMonthUtc->addDay(),
            'submitted_date_unknown' => false,
            'proof_file_missing' => true,
            'decision' => PaymentReviewDecision::Declined,
            'decided_by_user_id' => $reporter->id,
            'decided_at' => $inMonthUtc->addDay()->addMinutes(10),
            'decline_reason' => PaymentDeclineReason::MismatchOrOther,
            'claimed_obligations_snapshot' => [
                [
                    'obligationId' => (string) $unpaidTwo->id,
                    'title' => $balanceDefinition->title,
                    'obligationKind' => ObligationKind::HistoricalBalance->value,
                    'fiscalYearLabel' => null,
                    'coveredPeriodLabel' => 'Pre-2024',
                    'amountOwed' => '5500000000.25',
                ],
            ],
        ]);

        $undatedSubmission = PaymentSubmission::query()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'status' => PaymentSubmissionStatus::Declined,
            'submitted_amount' => '6000000000.00',
            'transfer_date' => null,
        ]);

        $undatedFirstAttempt = PaymentReviewAttempt::query()->create([
            'payment_submission_id' => $undatedSubmission->id,
            'attempt_number' => 1,
            'previous_attempt_id' => null,
            'is_current' => false,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'submitted_amount' => '6000000000.00',
            'transfer_date' => null,
            'submitted_at' => null,
            'submitted_date_unknown' => true,
            'proof_file_missing' => true,
            'decision' => PaymentReviewDecision::Declined,
            'decided_by_user_id' => $reporter->id,
            'decided_at' => $inMonthUtc,
            'decline_reason' => PaymentDeclineReason::MismatchOrOther,
            'claimed_obligations_snapshot' => [
                [
                    'obligationId' => (string) $unpaidOne->id,
                    'title' => $balanceDefinition->title,
                    'obligationKind' => ObligationKind::HistoricalBalance->value,
                    'fiscalYearLabel' => null,
                    'coveredPeriodLabel' => 'Pre-2024',
                    'amountOwed' => '6000000000.00',
                ],
            ],
        ]);

        PaymentReviewAttempt::query()->create([
            'payment_submission_id' => $undatedSubmission->id,
            'attempt_number' => 2,
            'previous_attempt_id' => $undatedFirstAttempt->id,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'submitted_amount' => '7000000000.00',
            'transfer_date' => null,
            'submitted_at' => null,
            'submitted_date_unknown' => true,
            'proof_file_missing' => true,
            'decision' => PaymentReviewDecision::Declined,
            'decided_by_user_id' => $reporter->id,
            'decided_at' => $inMonthUtc->addMinute(),
            'decline_reason' => PaymentDeclineReason::MismatchOrOther,
            'claimed_obligations_snapshot' => [
                [
                    'obligationId' => (string) $unpaidTwo->id,
                    'title' => $balanceDefinition->title,
                    'obligationKind' => ObligationKind::HistoricalBalance->value,
                    'fiscalYearLabel' => null,
                    'coveredPeriodLabel' => 'Pre-2024',
                    'amountOwed' => '5500000000.25',
                ],
            ],
        ]);

        $confirmedOne = ConfirmedPayment::query()->create([
            'payment_submission_id' => null,
            'payment_review_attempt_id' => null,
            'member_id' => $member->id,
            'confirmed_amount' => '6000000000.00',
            'approved_by_user_id' => $reporter->id,
            'approved_at' => $inMonthUtc,
            'approval_date_unknown' => false,
        ]);

        PaymentAllocation::query()->create([
            'confirmed_payment_id' => $confirmedOne->id,
            'obligation_id' => $paidOne->id,
            'allocated_amount' => '6000000000.00',
        ]);

        $confirmedTwo = ConfirmedPayment::query()->create([
            'payment_submission_id' => null,
            'payment_review_attempt_id' => null,
            'member_id' => $member->id,
            'confirmed_amount' => '6250000000.50',
            'approved_by_user_id' => $reporter->id,
            'approved_at' => $inMonthUtc->addHour(),
            'approval_date_unknown' => false,
        ]);

        PaymentAllocation::query()->create([
            'confirmed_payment_id' => $confirmedTwo->id,
            'obligation_id' => $paidTwo->id,
            'allocated_amount' => '6250000000.50',
        ]);

        ConfirmedPayment::query()->create([
            'payment_submission_id' => null,
            'payment_review_attempt_id' => null,
            'member_id' => $member->id,
            'confirmed_amount' => '6000000000.00',
            'approved_by_user_id' => $reporter->id,
            'approved_at' => null,
            'approval_date_unknown' => true,
        ]);

        ConfirmedPayment::query()->create([
            'payment_submission_id' => null,
            'payment_review_attempt_id' => null,
            'member_id' => $member->id,
            'confirmed_amount' => '6500000000.00',
            'approved_by_user_id' => $reporter->id,
            'approved_at' => null,
            'approval_date_unknown' => true,
        ]);

        $this->actingAs($reporter)
            ->get('/staff/finance/reports/recorded-activity?month=2026-08')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('summary.recordedAttemptAmountTotal', '11500000000.75')
                ->where('reconciliation.monetaryTotal', '13000000000.00')
            );

        $this->actingAs($reporter)
            ->get('/staff/finance/reports/verified-collections?month=2026-08')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('summary.confirmedAmountTotal', '12250000000.50')
                ->where('summary.allocatedAmountTotal', '12250000000.50')
                ->where('summary.assessedAmountTotal', '12250000000.50')
                ->where('summary.historicalBalancesAllocatedTotal', '12250000000.50')
                ->where('reconciliation.monetaryTotal', '12500000000.00')
            );

        $this->actingAs($reporter)
            ->get('/staff/finance/reports/outstanding?month=2026-08')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('summary.totalUnsettledAmountTotal', '11500000000.25')
                ->where('summary.unpaidWithoutPendingProofAmountTotal', '11500000000.25')
                ->where('summary.historicalBalancesAmountTotal', '11500000000.25')
                ->where('reconciliation.monetaryTotal', '15000000000.00')
            );
    }
}
