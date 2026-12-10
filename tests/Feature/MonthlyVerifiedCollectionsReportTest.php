<?php

namespace Tests\Feature;

use App\Actions\Finance\AssignDuesAssessments;
use App\Actions\Finance\ConfirmPaymentSubmission;
use App\Actions\Finance\DeclinePaymentSubmission;
use App\Actions\Finance\ReplacePaymentProof;
use App\Actions\Finance\SubmitPaymentProof;
use App\Actions\Finance\UpdateFeeSchedule;
use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\ObligationKind;
use App\Enums\ObligationProvenanceSource;
use App\Enums\ObligationStatus;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentSubmitterRole;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\ConfirmedPayment;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleComponent;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MonthlyVerifiedCollectionsReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_anti_inflation_buckets_by_approved_at_counts_confirmed_payment_once_and_ignores_post_assignment_fee_schedule_edits(): void
    {
        Storage::fake('payment_proofs');

        $classification = MembershipClassification::activeDefault();
        $member = Member::factory()->create([
            'first_name' => 'Marco',
            'middle_name' => 'Dizon',
            'last_name' => 'Reyes',
            'pma_number' => 'PMA-FR02-1001',
            'prc_number' => '0099001',
            'membership_classification_id' => $classification->id,
            'membership_classification' => $classification->name,
        ]);
        $memberUser = User::factory()->forMember($member)->create();

        $staffUser = User::factory()->create(['member_id' => null]);
        $staffUser->grantPermission(Permission::ManageFinanceSchedules);
        $staffUser->grantPermission(Permission::ManageFinanceAssessments);
        $staffUser->grantPermission(Permission::VerifyPayments);

        $reportsUser = User::factory()->create(['member_id' => null]);
        $reportsUser->grantPermission(Permission::ViewFinancialReports);

        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $feeSchedule = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues FY 2025-2026',
            'kind' => FeeScheduleKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'membership_classification_id' => $classification->id,
            'nominal_total' => '2900.00',
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $feeSchedule->id,
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => '1500.00',
            'sort_order' => 0,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $feeSchedule->id,
            'component_type' => FeeScheduleComponentType::AcmsDues,
            'label' => 'ACMS Dues',
            'amount' => '900.00',
            'sort_order' => 1,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $feeSchedule->id,
            'component_type' => FeeScheduleComponentType::MutualAidDues,
            'label' => 'Mutual Aid Dues',
            'amount' => '500.00',
            'sort_order' => 2,
        ]);

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-05 03:00:00', 'UTC'));

            $assigned = app(AssignDuesAssessments::class)->execute($staffUser, [
                'fee_schedule_id' => $feeSchedule->id,
                'target_mode' => 'individual',
                'member_id' => $member->id,
                'member_ids' => [],
                'membership_classification_id' => null,
            ]);
            $obligation = $assigned->firstOrFail();

            $pdfBytes = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-10 04:00:00', 'UTC'));
            $submission = app(SubmitPaymentProof::class)->execute(
                $memberUser,
                $member,
                PaymentSubmitterRole::Member,
                Money::fromDecimalString('2900.00'),
                CarbonImmutable::parse('2026-05-10', 'UTC'),
                [$obligation->id],
                UploadedFile::fake()->createWithContent('attempt-1.pdf', $pdfBytes),
            );
            $attempt1 = $submission->currentAttempt;
            $this->assertNotNull($attempt1);

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-12 04:00:00', 'UTC'));
            app(DeclinePaymentSubmission::class)->execute(
                $staffUser,
                $submission,
                $attempt1->id,
                PaymentDeclineReason::UnreadableOrWrongProof,
                'First slip was blurry.',
            );

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-20 04:00:00', 'UTC'));
            $replacementAttempt = app(ReplacePaymentProof::class)->execute(
                $memberUser,
                $submission->fresh() ?? $submission,
                PaymentSubmitterRole::Member,
                Money::fromDecimalString('2900.00'),
                CarbonImmutable::parse('2026-05-20', 'UTC'),
                UploadedFile::fake()->createWithContent('attempt-2.pdf', $pdfBytes),
            );

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-05 02:30:00', 'UTC'));
            $confirmedPayment = app(ConfirmPaymentSubmission::class)->execute(
                $staffUser,
                $submission->fresh() ?? $submission,
                $replacementAttempt->id,
                [
                    [
                        'obligation_id' => $obligation->id,
                        'allocated_amount' => Money::fromDecimalString('2900.00'),
                    ],
                ],
                'Verified against June bank statement.',
            );

            app(UpdateFeeSchedule::class)->execute($feeSchedule->fresh() ?? $feeSchedule, [
                'name' => 'Regular Annual Dues FY 2025-2026 (Edited Later)',
                'description' => 'Updated fee rate after assignment.',
                'kind' => FeeScheduleKind::AnnualDues,
                'fiscal_year_id' => $fiscalYear->id,
                'membership_classification_id' => $classification->id,
                'exemption_metadata' => null,
                'components' => [
                    [
                        'component_type' => FeeScheduleComponentType::PmaDues,
                        'label' => 'PMA Dues',
                        'amount' => Money::fromDecimalString('2500.00'),
                        'is_exempt' => false,
                    ],
                    [
                        'component_type' => FeeScheduleComponentType::AcmsDues,
                        'label' => 'ACMS Dues',
                        'amount' => Money::fromDecimalString('1500.00'),
                        'is_exempt' => false,
                    ],
                    [
                        'component_type' => FeeScheduleComponentType::MutualAidDues,
                        'label' => 'Mutual Aid Dues',
                        'amount' => Money::fromDecimalString('500.00'),
                        'is_exempt' => false,
                    ],
                ],
            ]);
        } finally {
            CarbonImmutable::setTestNow();
        }

        $this->actingAs($reportsUser)
            ->get('/staff/finance/reports/verified-collections?month=2026-05')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/reports/verified-collections')
                ->where('reportCode', 'FR-02')
                ->where('period.month', '2026-05')
                ->has('rows', 0)
                ->where('summary.confirmedPaymentsCount', 0)
                ->where('summary.confirmedAmountTotal', '0.00')
                ->where('summary.allocatedAmountTotal', '0.00'),
            );

        $executedSql = [];
        DB::listen(static function (QueryExecuted $query) use (&$executedSql): void {
            $executedSql[] = strtolower($query->sql);
        });

        $this->actingAs($reportsUser)
            ->get('/staff/finance/reports/verified-collections?month=2026-06')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/reports/verified-collections')
                ->where('reportCode', 'FR-02')
                ->where('period.month', '2026-06')
                ->where('period.label', 'June 2026')
                ->where('period.timezone', 'Asia/Manila')
                ->where('summary.confirmedPaymentsCount', 1)
                ->where('summary.allocationsCount', 1)
                ->where('summary.confirmedAmountTotal', '2900.00')
                ->where('summary.allocatedAmountTotal', '2900.00')
                ->where('summary.assessedAmountTotal', '2900.00')
                ->where('summary.duesAssessmentsCount', 1)
                ->where('summary.duesAssessmentsAllocatedTotal', '2900.00')
                ->where('summary.historicalBalancesCount', 0)
                ->where('summary.historicalBalancesAllocatedTotal', '0.00')
                ->where('reconciliation.hasUndatedRecords', false)
                ->has('rows', 1)
                ->where('rows.0.confirmedPaymentId', (string) $confirmedPayment->id)
                ->where('rows.0.confirmedAmount', '2900.00')
                ->where('rows.0.allocatedTotal', '2900.00')
                ->where('rows.0.assessedTotal', '2900.00')
                ->where('rows.0.member.fullName', 'Marco Dizon Reyes')
                ->where('rows.0.member.pmaNumber', 'PMA-FR02-1001')
                ->where('rows.0.member.prcNumber', '0099001')
                ->has('rows.0.allocations', 1)
                ->where('rows.0.allocations.0.title', 'Regular Annual Dues FY 2025-2026')
                ->where('rows.0.allocations.0.obligationCategoryLabel', 'Dues assessment')
                ->where('rows.0.allocations.0.amountOwed', '2900.00')
                ->where('rows.0.allocations.0.allocatedAmount', '2900.00'),
            );

        foreach ($executedSql as $sql) {
            $this->assertStringNotContainsString('payment_review_attempts', $sql);
        }
    }

    public function test_computes_exact_minor_unit_totals_across_asia_manila_boundaries_multi_obligation_payments_historical_balances_and_excludes_voided(): void
    {
        $reportsUser = User::factory()->create(['member_id' => null]);
        $reportsUser->grantPermission(Permission::ViewFinancialReports);

        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
        ]);
        $approver = User::factory()->create(['member_id' => null]);

        $fy2026 = FiscalYear::factory()->create([
            'label' => 'FY 2026-2027',
            'starts_on' => '2026-06-01',
            'ends_on' => '2027-05-31',
        ]);
        $balanceDef = BalanceDefinition::factory()->create([
            'title' => 'Prior Years Dues Arrears',
        ]);

        $mayBoundaryObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'original_amount_owed' => '999.99',
            'amount_owed' => '999.99',
        ]);
        $mayPayment = ConfirmedPayment::factory()->create([
            'member_id' => $member->id,
            'approved_by_user_id' => $approver->id,
            'confirmed_amount' => '999.99',
            'approved_at' => CarbonImmutable::parse('2026-05-31 15:59:59', 'UTC'),
            'approval_date_unknown' => false,
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $mayPayment->id,
            'obligation_id' => $mayBoundaryObligation->id,
            'allocated_amount' => '999.99',
        ]);

        $duesObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fy2026->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'original_amount_owed' => '2900.35',
            'amount_owed' => '2900.35',
        ]);
        $historicalBalanceObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => null,
            'fee_schedule_id' => null,
            'balance_definition_id' => $balanceDef->id,
            'obligation_kind' => ObligationKind::HistoricalBalance,
            'covered_period_label' => 'Pre-2024 Paper Ledger',
            'provenance_source' => ObligationProvenanceSource::PaperRecord,
            'original_amount_owed' => '1250.65',
            'amount_owed' => '1250.65',
        ]);

        $multiObligationPayment = ConfirmedPayment::factory()->create([
            'member_id' => $member->id,
            'approved_by_user_id' => $approver->id,
            'confirmed_amount' => '4151.00',
            'approved_at' => CarbonImmutable::parse('2026-05-31 16:00:00', 'UTC'),
            'approval_date_unknown' => false,
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $multiObligationPayment->id,
            'obligation_id' => $duesObligation->id,
            'allocated_amount' => '2900.35',
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $multiObligationPayment->id,
            'obligation_id' => $historicalBalanceObligation->id,
            'allocated_amount' => '1250.65',
        ]);

        $endOfJuneObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fy2026->id,
            'obligation_kind' => ObligationKind::SpecialAssessment,
            'original_amount_owed' => '1000.10',
            'amount_owed' => '1000.10',
        ]);
        $endOfJunePayment = ConfirmedPayment::factory()->create([
            'member_id' => $member->id,
            'approved_by_user_id' => $approver->id,
            'confirmed_amount' => '1000.10',
            'approved_at' => CarbonImmutable::parse('2026-06-30 15:59:59', 'UTC'),
            'approval_date_unknown' => false,
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $endOfJunePayment->id,
            'obligation_id' => $endOfJuneObligation->id,
            'allocated_amount' => '1000.10',
        ]);

        $voidedObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'status' => ObligationStatus::Voided,
            'voided_at' => CarbonImmutable::parse('2026-06-15 00:00:00', 'UTC'),
            'original_amount_owed' => '777.00',
            'amount_owed' => '777.00',
        ]);
        $voidedPayment = ConfirmedPayment::factory()->create([
            'member_id' => $member->id,
            'approved_by_user_id' => $approver->id,
            'confirmed_amount' => '777.00',
            'approved_at' => CarbonImmutable::parse('2026-06-15 05:00:00', 'UTC'),
            'approval_date_unknown' => false,
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $voidedPayment->id,
            'obligation_id' => $voidedObligation->id,
            'allocated_amount' => '777.00',
        ]);

        $julyBoundaryObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'original_amount_owed' => '555.00',
            'amount_owed' => '555.00',
        ]);
        $julyPayment = ConfirmedPayment::factory()->create([
            'member_id' => $member->id,
            'approved_by_user_id' => $approver->id,
            'confirmed_amount' => '555.00',
            'approved_at' => CarbonImmutable::parse('2026-06-30 16:00:00', 'UTC'),
            'approval_date_unknown' => false,
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $julyPayment->id,
            'obligation_id' => $julyBoundaryObligation->id,
            'allocated_amount' => '555.00',
        ]);

        $this->actingAs($reportsUser)
            ->get('/staff/finance/reports/verified-collections?month=2026-06')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/reports/verified-collections')
                ->has('rows', 2)
                ->where('summary.confirmedPaymentsCount', 2)
                ->where('summary.allocationsCount', 3)
                ->where('summary.confirmedAmountTotal', '5151.10')
                ->where('summary.allocatedAmountTotal', '5151.10')
                ->where('summary.assessedAmountTotal', '5151.10')
                ->where('summary.duesAssessmentsCount', 2)
                ->where('summary.duesAssessmentsAllocatedTotal', '3900.45')
                ->where('summary.historicalBalancesCount', 1)
                ->where('summary.historicalBalancesAllocatedTotal', '1250.65')
                ->where('rows.0.confirmedPaymentId', (string) $multiObligationPayment->id)
                ->where('rows.0.confirmedAmount', '4151.00')
                ->has('rows.0.allocations', 2)
                ->where('rows.0.allocations.0.obligationCategoryLabel', 'Dues assessment')
                ->where('rows.0.allocations.1.obligationCategoryLabel', 'Historical balance')
                ->where('rows.0.allocations.1.coveredPeriodLabel', 'Pre-2024 Paper Ledger')
                ->where('rows.0.allocations.1.provenanceSourceLabel', 'Paper Record')
                ->where('rows.1.confirmedPaymentId', (string) $endOfJunePayment->id)
                ->where('rows.1.confirmedAmount', '1000.10'),
            );
    }

    public function test_excludes_unknown_approval_date_payments_from_calendar_totals_and_surfaces_them_in_reconciliation_callout(): void
    {
        $reportsUser = User::factory()->create(['member_id' => null]);
        $reportsUser->grantPermission(Permission::ViewFinancialReports);

        $member = Member::factory()->create();
        $approver = User::factory()->create(['member_id' => null]);

        $obligationA = Obligation::factory()->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2100.30',
            'amount_owed' => '2100.30',
        ]);
        $undatedPaymentA = ConfirmedPayment::factory()->approvalDateUnknown()->create([
            'member_id' => $member->id,
            'approved_by_user_id' => $approver->id,
            'confirmed_amount' => '2100.30',
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $undatedPaymentA->id,
            'obligation_id' => $obligationA->id,
            'allocated_amount' => '2100.30',
        ]);

        $obligationB = Obligation::factory()->create([
            'member_id' => $member->id,
            'original_amount_owed' => '899.70',
            'amount_owed' => '899.70',
        ]);
        $undatedPaymentB = ConfirmedPayment::factory()->approvalDateUnknown()->create([
            'member_id' => $member->id,
            'approved_by_user_id' => $approver->id,
            'confirmed_amount' => '899.70',
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $undatedPaymentB->id,
            'obligation_id' => $obligationB->id,
            'allocated_amount' => '899.70',
        ]);

        $this->actingAs($reportsUser)
            ->get('/staff/finance/reports/verified-collections?month=2026-06')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/reports/verified-collections')
                ->has('rows', 0)
                ->where('summary.confirmedPaymentsCount', 0)
                ->where('summary.confirmedAmountTotal', '0.00')
                ->where('reconciliation.hasUndatedRecords', true)
                ->where('reconciliation.recordCount', 2)
                ->where('reconciliation.monetaryTotal', '3000.00')
                ->where('reconciliation.dateFieldLabel', 'approved_at'),
            );

        $this->assertNull($undatedPaymentA->fresh()?->approved_at);
        $this->assertTrue($undatedPaymentA->fresh()?->approval_date_unknown);
    }

    public function test_rejects_invalid_month_query_parameter(): void
    {
        $reportsUser = User::factory()->create(['member_id' => null]);
        $reportsUser->grantPermission(Permission::ViewFinancialReports);

        $this->actingAs($reportsUser)
            ->from('/staff/finance/reports/verified-collections')
            ->get('/staff/finance/reports/verified-collections?month=bad-month')
            ->assertRedirect('/staff/finance/reports/verified-collections')
            ->assertSessionHasErrors('month');
    }
}
