<?php

namespace Tests\Feature;

use App\Actions\Finance\ConfirmPaymentSubmission;
use App\Enums\CogsEligibilityCheckCode;
use App\Enums\CogsEligibilityFindingState;
use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\MemberObligationDisplayStatus;
use App\Enums\ObligationEventType;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaidAllocationCorrectionDisposition;
use App\Enums\PaidAllocationCorrectionScope;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Models\CogsCertificate;
use App\Models\ConfirmedPayment;
use App\Models\ConfirmedPaymentTransfer;
use App\Models\ConfirmedPaymentTransferAllocation;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleComponent;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\ObligationEvent;
use App\Models\PaidAllocationCorrection;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use App\Queries\Certificates\EvaluateCogsEligibility;
use App\Queries\Finance\MonthlyOutstandingObligationsQuery;
use App\Queries\Finance\MonthlyVerifiedCollectionsQuery;
use App\Support\Finance\ManilaReportMonth;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PaidAllocationCorrectionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthorized_users_missing_authority_unspecified_dispositions_closed_periods_and_invalid_targets_are_denied_without_changing_db_or_reports(): void
    {
        $nowUtc = CarbonImmutable::now('UTC');
        $todayManila = $nowUtc->setTimezone(ManilaReportMonth::TIMEZONE);
        $currentMonth = ManilaReportMonth::fromYearMonth($todayManila->format('Y-m'));

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $assessmentsStaff = User::factory()->create(['member_id' => null]);
        $assessmentsStaff->grantPermission(Permission::ManageFinanceAssessments);

        $correctionsOfficer = User::factory()->create(['member_id' => null]);
        $correctionsOfficer->grantPermission(Permission::CorrectPaidAllocations);

        $outsider = User::factory()->create(['member_id' => null]);

        $regular = MembershipClassification::activeDefault();
        $member = Member::factory()->create(['membership_classification_id' => $regular->id]);
        $memberUser = User::factory()->forMember($member)->create();
        $otherMember = Member::factory()->create(['membership_classification_id' => $regular->id]);

        $fy2024 = FiscalYear::factory()->create([
            'label' => 'FY 2024-2025',
            'starts_on' => '2024-06-01',
            'ends_on' => '2025-05-31',
        ]);
        $fy2025 = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $obligation2025 = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $nowUtc,
            'assigned_date_unknown' => false,
        ]);

        $obligation2024 = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $nowUtc,
            'assigned_date_unknown' => false,
        ]);

        $mismatchedAmountObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::SpecialAssessment,
            'fiscal_year_id' => $fy2024->id,
            'original_amount_owed' => '1500.00',
            'amount_owed' => '1500.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $nowUtc,
            'assigned_date_unknown' => false,
        ]);

        $voidedObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Voided,
            'voided_at' => $nowUtc,
            'assigned_at' => $nowUtc,
            'assigned_date_unknown' => false,
        ]);

        $sameYearObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::SpecialAssessment,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $nowUtc,
            'assigned_date_unknown' => false,
        ]);

        $otherMemberObligation = Obligation::factory()->create([
            'member_id' => $otherMember->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $nowUtc,
            'assigned_date_unknown' => false,
        ]);

        $alreadyPaidObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $nowUtc,
            'assigned_date_unknown' => false,
        ]);
        $otherConfirmedPayment = ConfirmedPayment::factory()->create([
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => $nowUtc,
            'approval_date_unknown' => false,
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $otherConfirmedPayment->id,
            'obligation_id' => $alreadyPaidObligation->id,
            'allocated_amount' => '2900.00',
        ]);

        $awaitingObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $nowUtc,
            'assigned_date_unknown' => false,
        ]);
        $awaitingSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '2900.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $awaitingSubmission->id,
            'obligation_id' => $awaitingObligation->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $awaitingSubmission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '2900.00',
            'decision' => PaymentReviewDecision::Pending,
        ]);

        [$submission, $confirmedPayment] = $this->createAndConfirmSubmission(
            $verifier,
            $member,
            $memberUser,
            $obligation2025,
        );

        $beforeFr02 = app(MonthlyVerifiedCollectionsQuery::class)->execute($currentMonth);
        $beforeFr03 = app(MonthlyOutstandingObligationsQuery::class)->execute($currentMonth);

        $validPayload = [
            'source_obligation_id' => $obligation2025->id,
            'target_obligation_id' => $obligation2024->id,
            'correction_disposition' => PaidAllocationCorrectionDisposition::ReallocateWrongYearObligation->value,
            'correction_scope' => PaidAllocationCorrectionScope::MemberAllocationError->value,
            'external_authority_reference' => 'SYN-FIN-AUTH-2026-100',
            'reason' => 'Wrong year selected by member.',
            'effective_date_local' => $todayManila->toDateString(),
            'expected_allocation_version' => 1,
        ];

        foreach ([$verifier, $assessmentsStaff, $memberUser, $outsider] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->postJson("/staff/finance/verifications/{$submission->id}/correct-allocation", $validPayload)
                ->assertForbidden();
        }

        $this->actingAs($correctionsOfficer)
            ->postJson("/staff/finance/verifications/{$submission->id}/correct-allocation", array_merge($validPayload, [
                'external_authority_reference' => '   ',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('external_authority_reference');

        $this->actingAs($correctionsOfficer)
            ->postJson("/staff/finance/verifications/{$submission->id}/correct-allocation", array_merge($validPayload, [
                'reason' => '',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');

        foreach (['reverse_payment', 'refund', 'negative_adjustment', 'closed_period_reopen'] as $disallowedDisposition) {
            $this->actingAs($correctionsOfficer)
                ->postJson("/staff/finance/verifications/{$submission->id}/correct-allocation", array_merge($validPayload, [
                    'correction_disposition' => $disallowedDisposition,
                ]))
                ->assertStatus(422)
                ->assertJsonValidationErrors('correction_disposition');
        }

        $priorMonthDate = $todayManila->startOfMonth()->subDay()->toDateString();
        $this->actingAs($correctionsOfficer)
            ->postJson("/staff/finance/verifications/{$submission->id}/correct-allocation", array_merge($validPayload, [
                'effective_date_local' => $priorMonthDate,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('effective_date_local');

        foreach ([
            $obligation2025->id,
            $mismatchedAmountObligation->id,
            $voidedObligation->id,
            $sameYearObligation->id,
            $otherMemberObligation->id,
            $alreadyPaidObligation->id,
            $awaitingObligation->id,
        ] as $invalidTargetId) {
            $this->actingAs($correctionsOfficer)
                ->postJson("/staff/finance/verifications/{$submission->id}/correct-allocation", array_merge($validPayload, [
                    'target_obligation_id' => $invalidTargetId,
                ]))
                ->assertStatus(422)
                ->assertJsonValidationErrors('target_obligation_id');
        }

        $this->assertSame(0, PaidAllocationCorrection::query()->count());
        $this->assertSame(0, ObligationEvent::query()->count());
        $this->assertSame(1, $confirmedPayment->fresh()?->allocation_version);
        $this->assertDatabaseHas('payment_allocations', [
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $obligation2025->id,
        ]);
        $this->assertDatabaseMissing('payment_allocations', [
            'obligation_id' => $obligation2024->id,
        ]);

        $afterFr02 = app(MonthlyVerifiedCollectionsQuery::class)->execute($currentMonth);
        $afterFr03 = app(MonthlyOutstandingObligationsQuery::class)->execute($currentMonth);
        $this->assertSame($beforeFr02['summary'], $afterFr02['summary']);
        $this->assertSame($beforeFr03['summary'], $afterFr03['summary']);

        $closedObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $nowUtc->subMonths(2),
            'assigned_date_unknown' => false,
        ]);
        [$closedSubmission, $closedConfirmedPayment] = $this->createAndConfirmSubmission(
            $verifier,
            $member,
            $memberUser,
            $closedObligation,
        );
        $closedConfirmedPayment->update([
            'approved_at' => $todayManila->startOfMonth()->subDays(5)->utc(),
        ]);

        $this->actingAs($correctionsOfficer)
            ->postJson("/staff/finance/verifications/{$closedSubmission->id}/correct-allocation", array_merge($validPayload, [
                'source_obligation_id' => $closedObligation->id,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('effective_date_local');

        $this->assertSame(0, PaidAllocationCorrection::query()->count());
    }

    public function test_authorized_wrong_year_reallocation_preserves_original_payment_updates_all_operational_reads_and_blocks_unpaid_mutations_and_stale_retries(): void
    {
        $nowUtc = CarbonImmutable::now('UTC');
        $todayManila = $nowUtc->setTimezone(ManilaReportMonth::TIMEZONE);
        $currentMonth = ManilaReportMonth::fromYearMonth($todayManila->format('Y-m'));

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $correctionsOfficer = User::factory()->create(['member_id' => null]);
        $correctionsOfficer->grantPermission(Permission::CorrectPaidAllocations);

        $assessmentsStaff = User::factory()->create(['member_id' => null]);
        $assessmentsStaff->grantPermission(Permission::ManageFinanceAssessments);

        $regular = MembershipClassification::activeDefault();
        $member = Member::factory()->create([
            'membership_classification_id' => $regular->id,
            'licence_expiry_date' => '2029-12-31',
        ]);
        $memberUser = User::factory()->forMember($member)->create();

        $fy2024 = FiscalYear::factory()->create([
            'label' => 'FY 2024-2025',
            'starts_on' => '2024-06-01',
            'ends_on' => '2025-05-31',
        ]);
        $fy2025 = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $schedule2024 = $this->createAnnualDuesSchedule($fy2024, $regular, 'FY 2024-2025 Regular Dues');
        $schedule2025 = $this->createAnnualDuesSchedule($fy2025, $regular, 'FY 2025-2026 Regular Dues');

        $obligation2024 = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'fee_schedule_id' => $schedule2024->id,
            'original_schedule_snapshot' => [
                'feeScheduleId' => (string) $schedule2024->id,
                'name' => 'FY 2024-2025 Regular Dues',
                'description' => null,
                'kind' => FeeScheduleKind::AnnualDues->value,
                'fiscalYearId' => (string) $fy2024->id,
                'fiscalYearLabel' => 'FY 2024-2025',
                'membershipClassificationId' => (string) $regular->id,
                'membershipClassificationName' => $regular->name,
                'nominalTotal' => '2900.00',
            ],
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $nowUtc,
            'assigned_date_unknown' => false,
        ]);

        $obligation2025 = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'fee_schedule_id' => $schedule2025->id,
            'original_schedule_snapshot' => [
                'feeScheduleId' => (string) $schedule2025->id,
                'name' => 'FY 2025-2026 Regular Dues',
                'description' => null,
                'kind' => FeeScheduleKind::AnnualDues->value,
                'fiscalYearId' => (string) $fy2025->id,
                'fiscalYearLabel' => 'FY 2025-2026',
                'membershipClassificationId' => (string) $regular->id,
                'membershipClassificationName' => $regular->name,
                'nominalTotal' => '2900.00',
            ],
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $nowUtc,
            'assigned_date_unknown' => false,
        ]);

        [$submission, $confirmedPayment] = $this->createAndConfirmSubmission(
            $verifier,
            $member,
            $memberUser,
            $obligation2025,
        );

        $originalApprovedAt = $confirmedPayment->approved_at?->toIso8601String();
        $payload = [
            'source_obligation_id' => $obligation2025->id,
            'target_obligation_id' => $obligation2024->id,
            'correction_disposition' => PaidAllocationCorrectionDisposition::ReallocateWrongYearObligation->value,
            'correction_scope' => PaidAllocationCorrectionScope::MemberAllocationError->value,
            'external_authority_reference' => 'SYN-FIN-AUTH-2026-202',
            'reason' => 'Member selected FY 2025-2026 by mistake; payment was intended to clear FY 2024-2025 arrears.',
            'effective_date_local' => $todayManila->toDateString(),
            'expected_allocation_version' => 1,
            'idempotency_key' => 'syn-reallocate-2025-to-2024',
        ];

        $this->actingAs($correctionsOfficer)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/correct-allocation", $payload)
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHas('status');

        $confirmedPayment->refresh();
        $this->assertSame('2900.00', $confirmedPayment->confirmed_amount->toDecimalString());
        $this->assertSame($originalApprovedAt, $confirmedPayment->approved_at?->toIso8601String());
        $this->assertSame(2, $confirmedPayment->allocation_version);

        $this->assertDatabaseHas('payment_submission_obligations', [
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation2025->id,
        ]);
        $this->assertDatabaseMissing('payment_allocations', [
            'obligation_id' => $obligation2025->id,
        ]);
        $this->assertDatabaseHas('payment_allocations', [
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $obligation2024->id,
            'allocated_amount' => '2900.00',
        ]);
        $this->assertDatabaseHas('confirmed_payment_transfer_allocations', [
            'obligation_id' => $obligation2024->id,
            'allocated_amount' => '2900.00',
        ]);
        $this->assertDatabaseMissing('confirmed_payment_transfer_allocations', [
            'obligation_id' => $obligation2025->id,
        ]);

        $correction = PaidAllocationCorrection::query()->firstOrFail();
        $this->assertSame($confirmedPayment->id, $correction->confirmed_payment_id);
        $this->assertSame($correctionsOfficer->id, $correction->actor_user_id);
        $this->assertSame(PaidAllocationCorrectionDisposition::ReallocateWrongYearObligation, $correction->correction_disposition);
        $this->assertSame(PaidAllocationCorrectionScope::MemberAllocationError, $correction->correction_scope);
        $this->assertSame('SYN-FIN-AUTH-2026-202', $correction->external_authority_reference);
        $this->assertSame('2900.00', $correction->before_allocated_total->toDecimalString());
        $this->assertSame('2900.00', $correction->after_allocated_total->toDecimalString());
        $this->assertSame((string) $obligation2025->id, $correction->before_allocations_snapshot[0]['obligationId']);
        $this->assertSame((string) $obligation2024->id, $correction->after_allocations_snapshot[0]['obligationId']);

        $this->assertDatabaseHas('obligation_events', [
            'obligation_id' => $obligation2025->id,
            'actor_user_id' => $correctionsOfficer->id,
            'event_type' => ObligationEventType::AllocationReallocatedOut->value,
            'external_approval_reference' => 'SYN-FIN-AUTH-2026-202',
        ]);
        $this->assertDatabaseHas('obligation_events', [
            'obligation_id' => $obligation2024->id,
            'actor_user_id' => $correctionsOfficer->id,
            'event_type' => ObligationEventType::AllocationReallocatedIn->value,
            'external_approval_reference' => 'SYN-FIN-AUTH-2026-202',
        ]);

        $this->actingAs($assessmentsStaff)
            ->from('/staff/finance/assessments')
            ->patch("/staff/finance/obligations/{$obligation2024->id}", [
                'amount_owed' => '2500.00',
                'reason' => 'Attempted unpaid revision on newly allocated obligation.',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('obligation');

        $this->actingAs($assessmentsStaff)
            ->from('/staff/finance/assessments')
            ->post("/staff/finance/obligations/{$obligation2024->id}/void", [
                'reason' => 'Attempted unpaid void on newly allocated obligation.',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('obligation');

        $this->actingAs($correctionsOfficer)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/correct-allocation", $payload)
            ->assertRedirect("/staff/finance/verifications/{$submission->id}");
        $this->assertSame(1, PaidAllocationCorrection::query()->count());
        $this->assertSame(2, $confirmedPayment->fresh()?->allocation_version);

        $this->actingAs($correctionsOfficer)
            ->postJson("/staff/finance/verifications/{$submission->id}/correct-allocation", array_merge($payload, [
                'source_obligation_id' => $obligation2024->id,
                'target_obligation_id' => $obligation2025->id,
                'expected_allocation_version' => 1,
                'idempotency_key' => 'stale-version-key',
            ]))
            ->assertStatus(409)
            ->assertJsonValidationErrors('expected_allocation_version');

        $this->actingAs($correctionsOfficer)
            ->get("/staff/finance/verifications/{$submission->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/verifications/show')
                ->where('submission.canDecide', false)
                ->where('submission.canCorrectPaidAllocation', true)
                ->where('submission.confirmedPayment.confirmedAmount', '2900.00')
                ->where('submission.confirmedPayment.allocationVersion', 2)
                ->where('submission.confirmedPayment.allocations.0.obligationId', (string) $obligation2024->id)
                ->where('submission.confirmedPayment.corrections.0.correctionScope', 'member_allocation_error')
                ->where('submission.confirmedPayment.corrections.0.externalAuthorityReference', 'SYN-FIN-AUTH-2026-202')
                ->where('submission.confirmedPayment.corrections.0.actorEmail', $correctionsOfficer->email)
                ->where('submission.confirmedPayment.corrections.0.beforeAllocations.0.obligationId', (string) $obligation2025->id)
                ->where('submission.confirmedPayment.corrections.0.afterAllocations.0.obligationId', (string) $obligation2024->id),
            );

        $this->actingAs($memberUser)
            ->get('/obligations')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/obligations')
                ->where('summary.paidCount', 1)
                ->where('summary.unpaidCount', 1)
                ->where('summary.totalUnpaidAmount', '2900.00')
                ->where('groups.0.groupLabel', 'FY 2025-2026')
                ->where('groups.0.obligations.0.displayStatus', MemberObligationDisplayStatus::Unpaid->value)
                ->where('groups.0.obligations.0.canSelectForSubmission', true)
                ->where('groups.1.groupLabel', 'FY 2024-2025')
                ->where('groups.1.obligations.0.displayStatus', MemberObligationDisplayStatus::Paid->value)
                ->where('groups.1.obligations.0.canSelectForSubmission', false)
                ->where('submissions.0.effectiveAllocations.0.obligationId', (string) $obligation2024->id)
                ->where('submissions.0.allocationCorrections.0.externalAuthorityReference', 'SYN-FIN-AUTH-2026-202')
                ->where('submissions.0.allocationCorrections.0.correctionScope', 'member_allocation_error'),
            );

        $fr02 = app(MonthlyVerifiedCollectionsQuery::class)->execute($currentMonth);
        $this->assertSame(1, $fr02['summary']['confirmedPaymentsCount']);
        $this->assertSame(1, $fr02['summary']['allocationsCount']);
        $this->assertSame('2900.00', $fr02['summary']['confirmedAmountTotal']);
        $this->assertSame('2900.00', $fr02['summary']['allocatedAmountTotal']);
        $this->assertSame((string) $obligation2024->id, $fr02['rows'][0]['allocations'][0]['obligationId']);
        $this->assertSame('FY 2024-2025', $fr02['rows'][0]['allocations'][0]['fiscalYearLabel']);
        $this->assertSame(1, $fr02['rows'][0]['correctionsCount']);
        $this->assertSame('member_allocation_error', $fr02['rows'][0]['latestCorrection']['correctionScope']);
        $this->assertSame('SYN-FIN-AUTH-2026-202', $fr02['rows'][0]['latestCorrection']['externalAuthorityReference']);

        $fr03 = app(MonthlyOutstandingObligationsQuery::class)->execute($currentMonth);
        $this->assertSame(1, $fr03['summary']['totalUnsettledCount']);
        $this->assertSame('2900.00', $fr03['summary']['totalUnsettledAmountTotal']);
        $this->assertSame((string) $obligation2025->id, $fr03['rows'][0]['obligationId']);
        $this->assertSame(MemberObligationDisplayStatus::Unpaid->value, $fr03['rows'][0]['settlementState']);

        $cogsEval2024 = app(EvaluateCogsEligibility::class)->evaluate($member, $fy2024, $nowUtc);
        $this->assertSame(
            CogsEligibilityFindingState::Satisfied,
            $cogsEval2024->finding(CogsEligibilityCheckCode::PeriodDues)->state,
        );

        $cogsEval2025 = app(EvaluateCogsEligibility::class)->evaluate($member, $fy2025, $nowUtc);
        $this->assertSame(
            CogsEligibilityFindingState::Unsatisfied,
            $cogsEval2025->finding(CogsEligibilityCheckCode::PeriodDues)->state,
        );
        $this->assertSame(
            CogsEligibilityFindingState::Satisfied,
            $cogsEval2025->finding(CogsEligibilityCheckCode::OlderArrears)->state,
        );
        $this->assertSame(0, CogsCertificate::query()->count());
    }

    public function test_multi_transfer_aggregate_confirmed_payment_moves_all_transfer_allocations_and_distinguishes_pma_remittance_adjustment(): void
    {
        $nowUtc = CarbonImmutable::now('UTC');
        $todayManila = $nowUtc->setTimezone(ManilaReportMonth::TIMEZONE);

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $correctionsOfficer = User::factory()->create(['member_id' => null]);
        $correctionsOfficer->grantPermission(Permission::CorrectPaidAllocations);

        $regular = MembershipClassification::activeDefault();
        $member = Member::factory()->create(['membership_classification_id' => $regular->id]);
        $memberUser = User::factory()->forMember($member)->create();

        $fy2024 = FiscalYear::factory()->create([
            'label' => 'FY 2024-2025',
            'starts_on' => '2024-06-01',
            'ends_on' => '2025-05-31',
        ]);
        $fy2025 = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $obligation2024 = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $nowUtc,
            'assigned_date_unknown' => false,
        ]);
        $obligation2025 = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $nowUtc,
            'assigned_date_unknown' => false,
        ]);

        $sub1 = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1500.00',
            'transfer_date' => $todayManila->toDateString(),
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $sub1->id,
            'obligation_id' => $obligation2025->id,
        ]);
        $attempt1 = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $sub1->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1500.00',
            'transfer_date' => $todayManila->toDateString(),
            'proof_sha256' => hash('sha256', 'transfer-one-proof'),
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $sub2 = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1400.00',
            'transfer_date' => $todayManila->toDateString(),
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $sub2->id,
            'obligation_id' => $obligation2025->id,
        ]);
        $attempt2 = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $sub2->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1400.00',
            'transfer_date' => $todayManila->toDateString(),
            'proof_sha256' => hash('sha256', 'transfer-two-proof'),
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $confirmedPayment = app(ConfirmPaymentSubmission::class)->execute(
            $verifier,
            $sub1,
            $attempt1->id,
            [['obligation_id' => $obligation2025->id, 'allocated_amount' => Money::fromDecimalString('2900.00')]],
            'Combined aggregate transfers.',
            [['payment_submission_id' => $sub2->id, 'payment_review_attempt_id' => $attempt2->id]],
        );

        $this->actingAs($correctionsOfficer)
            ->from("/staff/finance/verifications/{$sub2->id}")
            ->post("/staff/finance/verifications/{$sub2->id}/correct-allocation", [
                'source_obligation_id' => $obligation2025->id,
                'target_obligation_id' => $obligation2024->id,
                'correction_disposition' => PaidAllocationCorrectionDisposition::ReallocateWrongYearObligation->value,
                'correction_scope' => PaidAllocationCorrectionScope::PmaRemittanceAdjustment->value,
                'external_authority_reference' => 'SYN-PMA-ADJ-2026-099',
                'reason' => 'Aligned combined transfer allocation with authorized PMA remittance adjustment for FY 2024-2025.',
                'effective_date_local' => $todayManila->toDateString(),
                'expected_allocation_version' => 1,
            ])
            ->assertRedirect("/staff/finance/verifications/{$sub2->id}")
            ->assertSessionHas('status');

        $transferIds = ConfirmedPaymentTransfer::query()
            ->where('confirmed_payment_id', $confirmedPayment->id)
            ->pluck('id')
            ->all();

        $this->assertCount(2, $transferIds);
        $this->assertSame(
            0,
            ConfirmedPaymentTransferAllocation::query()
                ->whereIn('confirmed_payment_transfer_id', $transferIds)
                ->where('obligation_id', $obligation2025->id)
                ->count(),
        );
        $this->assertSame(
            2,
            ConfirmedPaymentTransferAllocation::query()
                ->whereIn('confirmed_payment_transfer_id', $transferIds)
                ->where('obligation_id', $obligation2024->id)
                ->count(),
        );

        $correction = PaidAllocationCorrection::query()->firstOrFail();
        $this->assertSame(PaidAllocationCorrectionScope::PmaRemittanceAdjustment, $correction->correction_scope);
    }

    /**
     * @return array{0: PaymentSubmission, 1: ConfirmedPayment}
     */
    private function createAndConfirmSubmission(
        User $verifier,
        Member $member,
        User $memberUser,
        Obligation $obligation,
    ): array {
        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => $obligation->amount_owed->toDecimalString(),
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);
        $attempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => $obligation->amount_owed->toDecimalString(),
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $confirmedPayment = app(ConfirmPaymentSubmission::class)->execute(
            $verifier,
            $submission,
            $attempt->id,
            [['obligation_id' => $obligation->id, 'allocated_amount' => $obligation->amount_owed]],
            'Verified against bank record.',
        );

        return [$submission->fresh() ?? $submission, $confirmedPayment];
    }

    private function createAnnualDuesSchedule(
        FiscalYear $fiscalYear,
        MembershipClassification $classification,
        string $name,
    ): FeeSchedule {
        $schedule = FeeSchedule::factory()->create([
            'name' => $name,
            'kind' => FeeScheduleKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'membership_classification_id' => $classification->id,
            'nominal_total' => '2900.00',
            'is_active' => true,
        ]);

        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => '1500.00',
            'sort_order' => 0,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::AcmsDues,
            'label' => 'ACMS Dues',
            'amount' => '900.00',
            'sort_order' => 1,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::MutualAidDues,
            'label' => 'Mutual Aid Dues',
            'amount' => '500.00',
            'sort_order' => 2,
        ]);

        return $schedule;
    }
}
