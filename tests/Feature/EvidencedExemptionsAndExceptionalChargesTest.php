<?php

namespace Tests\Feature;

use App\Actions\Finance\ConfirmPaymentSubmission;
use App\Actions\Finance\SubmitPaymentProof;
use App\Enums\CogsEligibilityCheckCode;
use App\Enums\CogsEligibilityFindingState;
use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\MemberAdminEventType;
use App\Enums\MemberObligationDisplayStatus;
use App\Enums\MemberStanding;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentSubmitterRole;
use App\Enums\Permission;
use App\Enums\SocietyDesignation;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateRelease;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleComponent;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\User;
use App\Queries\Certificates\EvaluateCogsEligibility;
use App\Queries\Finance\MonthlyOutstandingObligationsQuery;
use App\Support\Finance\ManilaReportMonth;
use App\Support\Finance\MultiYearReviewAid;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EvidencedExemptionsAndExceptionalChargesTest extends TestCase
{
    use RefreshDatabase;

    public function test_fee_schedule_schema_and_validation_allow_past_president_targeting_and_dated_evidence_while_refusing_unconfirmed_officer_targeting_and_undocumented_zero_schedules(): void
    {
        $regular = MembershipClassification::activeDefault();
        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceSchedules);

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Unconfirmed Officer Annual Dues FY 2025-2026',
                'kind' => FeeScheduleKind::AnnualDues->value,
                'fiscal_year_id' => (string) $fy2025->id,
                'membership_classification_id' => (string) $regular->id,
                'target_designation' => SocietyDesignation::Officer->value,
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '0.00', 'is_exempt' => true],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '200.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasErrors('target_designation');

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Inverted Effective Dates Schedule',
                'kind' => FeeScheduleKind::AnnualDues->value,
                'fiscal_year_id' => (string) $fy2025->id,
                'membership_classification_id' => (string) $regular->id,
                'target_designation' => SocietyDesignation::PastPresident->value,
                'effective_from' => '2026-05-31',
                'effective_until' => '2025-06-01',
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '0.00', 'is_exempt' => true],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '200.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasErrors('effective_until');

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Undocumented Zero Annual Dues',
                'kind' => FeeScheduleKind::AnnualDues->value,
                'fiscal_year_id' => (string) $fy2025->id,
                'membership_classification_id' => (string) $regular->id,
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '0.00', 'is_exempt' => true],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '0.00', 'is_exempt' => true],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '0.00', 'is_exempt' => true],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasErrors('exemption_rule_label');

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Regular Past President Annual Dues FY 2025-2026',
                'kind' => FeeScheduleKind::AnnualDues->value,
                'fiscal_year_id' => (string) $fy2025->id,
                'membership_classification_id' => (string) $regular->id,
                'target_designation' => SocietyDesignation::PastPresident->value,
                'effective_from' => '2025-06-01',
                'effective_until' => '2026-12-31',
                'evidence_reference' => 'SYN-GATE04-PP-2025-01',
                'exemption_rule_label' => 'Past President ACMS Dues Exemption',
                'exemption_notes' => 'ACMS dues exempt; PMA and Mutual Aid remain due.',
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '0.00', 'is_exempt' => true],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '200.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasNoErrors();

        $created = FeeSchedule::query()
            ->where('name', 'Regular Past President Annual Dues FY 2025-2026')
            ->sole();

        $this->assertSame(SocietyDesignation::PastPresident->value, $created->target_designation);
        $this->assertSame('2025-06-01', $created->effective_from?->toDateString());
        $this->assertSame('2026-12-31', $created->effective_until?->toDateString());
        $this->assertSame('SYN-GATE04-PP-2025-01', $created->evidence_reference);
        $this->assertSame('1700.00', $created->nominal_total->toDecimalString());

        $invalidDbRows = [
            [
                'name' => 'DB Officer Target Violation',
                'target_designation' => 'Officer',
                'effective_from' => null,
                'effective_until' => null,
                'evidence_reference' => null,
            ],
            [
                'name' => 'DB Inverted Window Violation',
                'target_designation' => null,
                'effective_from' => '2026-06-01',
                'effective_until' => '2026-05-31',
                'evidence_reference' => null,
            ],
            [
                'name' => 'DB Blank Evidence Ref Violation',
                'target_designation' => null,
                'effective_from' => null,
                'effective_until' => null,
                'evidence_reference' => '   ',
            ],
        ];

        foreach ($invalidDbRows as $invalidRow) {
            try {
                DB::transaction(static function () use ($fy2025, $invalidRow): void {
                    DB::table('fee_schedules')->insert(array_merge([
                        'kind' => FeeScheduleKind::AnnualDues->value,
                        'fiscal_year_id' => $fy2025->id,
                        'nominal_total' => '1700.00',
                        'is_active' => true,
                        'deactivated_at' => null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ], $invalidRow));
                });

                $this->fail(sprintf('Expected SQLSTATE 23514 for %s', $invalidRow['name']));
            } catch (QueryException $exception) {
                $this->assertSame('23514', $exception->getCode());
            }
        }
    }

    public function test_all_seven_approved_synthetic_dues_and_exemption_outcomes_assign_with_exact_centavos_and_preserved_original_components(): void
    {
        $regular = MembershipClassification::activeDefault();
        $life = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);
        $emeritus = MembershipClassification::factory()->create([
            'name' => 'Emeritus Member',
            'is_active' => true,
            'is_default' => false,
        ]);
        $documentedWaiverClass = MembershipClassification::factory()->create([
            'name' => 'Honorary Waived Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $regularMember = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Alfonso',
            'last_name' => 'Regular',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);
        $lifeMember = Member::factory()->forClassification($life)->create([
            'first_name' => 'Beatriz',
            'last_name' => 'Life',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);
        $regularPastPresident = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Carlos',
            'last_name' => 'RegPastPres',
            'standing' => MemberStanding::Active,
            'designations' => [SocietyDesignation::PastPresident->value],
        ]);
        $lifePastPresident = Member::factory()->forClassification($life)->create([
            'first_name' => 'Diana',
            'last_name' => 'LifePastPres',
            'standing' => MemberStanding::Active,
            'designations' => [SocietyDesignation::PastPresident->value],
        ]);
        $emeritusMember = Member::factory()->forClassification($emeritus)->create([
            'first_name' => 'Eduardo',
            'last_name' => 'Emeritus',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);
        $ordinaryNewMember = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Faye',
            'last_name' => 'NewEnrollee',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);
        $zeroExemptMember = Member::factory()->forClassification($documentedWaiverClass)->create([
            'first_name' => 'Gabriel',
            'last_name' => 'ZeroExempt',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);

        $regularSchedule = $this->createScheduleWithComponents(
            $fy,
            'Synthetic Regular Annual Dues FY 2025-2026',
            FeeScheduleKind::AnnualDues,
            $regular,
            null,
            null,
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '1500.00', false],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '900.00', false],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '500.00', false],
            ],
        );
        $lifeSchedule = $this->createScheduleWithComponents(
            $fy,
            'Synthetic Life Annual Dues FY 2025-2026',
            FeeScheduleKind::AnnualDues,
            $life,
            null,
            [
                'ruleLabel' => 'Life Member PMA Dues Exemption',
                'notes' => 'PMA dues exempt; ACMS and Mutual Aid dues remain due.',
                'exemptComponents' => [FeeScheduleComponentType::PmaDues->value],
            ],
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '0.00', true],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '900.00', false],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '500.00', false],
            ],
        );
        $regularPpSchedule = $this->createScheduleWithComponents(
            $fy,
            'Synthetic Regular Past President Annual Dues FY 2025-2026',
            FeeScheduleKind::AnnualDues,
            $regular,
            SocietyDesignation::PastPresident->value,
            [
                'ruleLabel' => 'Past President ACMS Dues Exemption',
                'notes' => 'ACMS dues exempt; PMA and Mutual Aid dues remain due.',
                'exemptComponents' => [FeeScheduleComponentType::AcmsDues->value],
            ],
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '1500.00', false],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '0.00', true],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '200.00', false],
            ],
            evidenceReference: 'SYN-PP-REG-2025',
        );
        $lifePpSchedule = $this->createScheduleWithComponents(
            $fy,
            'Synthetic Life Past President Annual Dues FY 2025-2026',
            FeeScheduleKind::AnnualDues,
            $life,
            SocietyDesignation::PastPresident->value,
            [
                'ruleLabel' => 'Life Past President PMA and ACMS Exemption',
                'notes' => 'PMA and ACMS dues exempt; Mutual Aid dues remain due.',
                'exemptComponents' => [
                    FeeScheduleComponentType::PmaDues->value,
                    FeeScheduleComponentType::AcmsDues->value,
                ],
            ],
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '0.00', true],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '0.00', true],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '200.00', false],
            ],
            evidenceReference: 'SYN-PP-LIFE-2025',
        );
        $emeritusSchedule = $this->createScheduleWithComponents(
            $fy,
            'Synthetic Emeritus Annual Dues FY 2025-2026',
            FeeScheduleKind::AnnualDues,
            $emeritus,
            null,
            [
                'ruleLabel' => 'Emeritus Member PMA and ACMS Exemption',
                'notes' => 'PMA and ACMS dues exempt; Mutual Aid dues remain due.',
                'exemptComponents' => [
                    FeeScheduleComponentType::PmaDues->value,
                    FeeScheduleComponentType::AcmsDues->value,
                ],
            ],
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '0.00', true],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '0.00', true],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '200.00', false],
            ],
        );
        $ordinaryNewSchedule = $this->createScheduleWithComponents(
            $fy,
            'Synthetic Ordinary New Member FY 2025-2026',
            FeeScheduleKind::NewMember,
            $regular,
            null,
            null,
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '1500.00', false],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '900.00', false],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '500.00', false],
                [FeeScheduleComponentType::AdditionalFee, 'Induction Fee', '500.00', false],
            ],
        );
        $zeroExemptSchedule = $this->createScheduleWithComponents(
            $fy,
            'Synthetic Documented Full Exemption FY 2025-2026',
            FeeScheduleKind::AnnualDues,
            $documentedWaiverClass,
            null,
            [
                'ruleLabel' => 'Documented Full Dues Waiver',
                'notes' => 'Authorized synthetic zero-dues waiver with preserved component lines.',
                'exemptComponents' => [
                    FeeScheduleComponentType::PmaDues->value,
                    FeeScheduleComponentType::AcmsDues->value,
                    FeeScheduleComponentType::MutualAidDues->value,
                ],
            ],
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '0.00', true],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '0.00', true],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '0.00', true],
            ],
            evidenceReference: 'SYN-WAIVER-2025-01',
        );

        $operator = $this->createAssessmentsOperator();

        $this->assignBatchViaPreview($operator, $regularSchedule, [$regularMember->id]);
        $this->assignCohortViaPreview($operator, $lifeSchedule, $life->id, expectedEligibleCount: 1, expectedTotal: '1400.00');
        $this->assignCohortViaPreview($operator, $regularPpSchedule, $regular->id, expectedEligibleCount: 1, expectedTotal: '1700.00');
        $this->assignCohortViaPreview($operator, $lifePpSchedule, $life->id, expectedEligibleCount: 1, expectedTotal: '200.00');
        $this->assignCohortViaPreview($operator, $emeritusSchedule, $emeritus->id, expectedEligibleCount: 1, expectedTotal: '200.00');
        $this->assignBatchViaPreview($operator, $ordinaryNewSchedule, [$ordinaryNewMember->id]);

        $zeroPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $zeroExemptSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $documentedWaiverClass->id,
            ])
            ->assertOk();

        $zeroPreview
            ->assertJsonPath('eligibleMemberCount', 1)
            ->assertJsonPath('perMemberAmount', '0.00')
            ->assertJsonPath('totalNewAmount', '0.00')
            ->assertJsonPath('isZeroOutcome', true)
            ->assertJsonPath('canExecute', true);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $zeroExemptSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $documentedWaiverClass->id,
                'preview_fingerprint' => (string) $zeroPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();

        $regularObligation = Obligation::query()->where('member_id', $regularMember->id)->sole();
        $lifeObligation = Obligation::query()->where('member_id', $lifeMember->id)->sole();
        $regularPpObligation = Obligation::query()->where('member_id', $regularPastPresident->id)->sole();
        $lifePpObligation = Obligation::query()->where('member_id', $lifePastPresident->id)->sole();
        $emeritusObligation = Obligation::query()->where('member_id', $emeritusMember->id)->sole();
        $newObligation = Obligation::query()->where('member_id', $ordinaryNewMember->id)->sole();
        $zeroObligation = Obligation::query()->where('member_id', $zeroExemptMember->id)->sole();

        $this->assertSame('2900.00', $regularObligation->amount_owed->toDecimalString());
        $this->assertSame('1400.00', $lifeObligation->amount_owed->toDecimalString());
        $this->assertSame('1700.00', $regularPpObligation->amount_owed->toDecimalString());
        $this->assertSame('200.00', $lifePpObligation->amount_owed->toDecimalString());
        $this->assertSame('200.00', $emeritusObligation->amount_owed->toDecimalString());
        $this->assertSame('3400.00', $newObligation->amount_owed->toDecimalString());
        $this->assertSame(ObligationKind::NewMember, $newObligation->obligation_kind);
        $this->assertSame('0.00', $zeroObligation->amount_owed->toDecimalString());
        $this->assertSame('0.00', $zeroObligation->original_amount_owed->toDecimalString());
        $this->assertSame(ObligationStatus::Active, $zeroObligation->status);

        $this->assertCount(3, $regularPpObligation->original_component_breakdown ?? []);
        $this->assertSame('Past President', $regularPpObligation->original_schedule_snapshot['targetDesignation'] ?? null);
        $this->assertSame('SYN-PP-REG-2025', $regularPpObligation->original_schedule_snapshot['evidenceReference'] ?? null);
        $this->assertSame(['acms_dues'], $regularPpObligation->original_exemption_basis['exemptComponents'] ?? null);

        $this->assertCount(3, $lifePpObligation->original_component_breakdown ?? []);
        $this->assertSame(['pma_dues', 'acms_dues'], $lifePpObligation->original_exemption_basis['exemptComponents'] ?? null);

        $this->assertCount(4, $newObligation->original_component_breakdown ?? []);
        $this->assertSame('Induction Fee', $newObligation->original_component_breakdown[3]['label'] ?? null);
        $this->assertSame('500.00', $newObligation->original_component_breakdown[3]['amount'] ?? null);

        $this->assertCount(3, $zeroObligation->original_component_breakdown ?? []);
        $this->assertSame($zeroObligation->original_component_breakdown, $zeroObligation->component_breakdown);
        $this->assertSame('Documented Full Dues Waiver', $zeroObligation->original_exemption_basis['ruleLabel'] ?? null);
        $this->assertSame($zeroObligation->original_exemption_basis, $zeroObligation->exemption_basis);
    }

    public function test_undocumented_zero_amount_schedule_is_refused_during_preview_and_assignment_with_zero_writes(): void
    {
        $regular = MembershipClassification::activeDefault();
        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);
        $member = Member::factory()->forClassification($regular)->create(['standing' => MemberStanding::Active]);

        $undocumentedZero = $this->createScheduleWithComponents(
            $fy,
            'Undocumented Zero Schedule FY 2025-2026',
            FeeScheduleKind::AnnualDues,
            $regular,
            null,
            null,
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '0.00', true],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '0.00', true],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '0.00', true],
            ],
        );

        $operator = $this->createAssessmentsOperator();

        $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $undocumentedZero->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fee_schedule_id');

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $undocumentedZero->id,
                'target_mode' => 'individual',
                'member_id' => (string) $member->id,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('fee_schedule_id');

        $this->assertSame(0, Obligation::query()->count());
    }

    public function test_dated_evidence_effective_windows_enforce_manila_boundaries_and_refuse_evidence_drift(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-15 10:00:00', 'Asia/Manila')->utc());

        $regular = MembershipClassification::activeDefault();
        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);
        $member = Member::factory()->forClassification($regular)->create([
            'standing' => MemberStanding::Active,
            'designations' => [SocietyDesignation::PastPresident->value],
        ]);

        $futureSchedule = $this->createScheduleWithComponents(
            $fy,
            'Future Effective Past President Dues',
            FeeScheduleKind::AnnualDues,
            $regular,
            SocietyDesignation::PastPresident->value,
            [
                'ruleLabel' => 'Past President ACMS Exemption',
                'notes' => 'Effective next month.',
                'exemptComponents' => [FeeScheduleComponentType::AcmsDues->value],
            ],
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '1500.00', false],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '0.00', true],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '200.00', false],
            ],
            effectiveFrom: '2026-04-01',
            effectiveUntil: '2026-05-31',
            evidenceReference: 'SYN-FUTURE-2026',
        );

        $expiredSchedule = $this->createScheduleWithComponents(
            $fy,
            'Expired Past President Dues',
            FeeScheduleKind::AnnualDues,
            $regular,
            SocietyDesignation::PastPresident->value,
            [
                'ruleLabel' => 'Past President ACMS Exemption',
                'notes' => 'Expired last month.',
                'exemptComponents' => [FeeScheduleComponentType::AcmsDues->value],
            ],
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '1500.00', false],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '0.00', true],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '200.00', false],
            ],
            effectiveFrom: '2025-06-01',
            effectiveUntil: '2026-03-14',
            evidenceReference: 'SYN-EXPIRED-2026',
        );

        $currentSchedule = $this->createScheduleWithComponents(
            $fy,
            'Active Window Past President Dues',
            FeeScheduleKind::AnnualDues,
            $regular,
            SocietyDesignation::PastPresident->value,
            [
                'ruleLabel' => 'Past President ACMS Exemption',
                'notes' => 'Active today.',
                'exemptComponents' => [FeeScheduleComponentType::AcmsDues->value],
            ],
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '1500.00', false],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '0.00', true],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '200.00', false],
            ],
            effectiveFrom: '2026-03-15',
            effectiveUntil: '2026-03-15',
            evidenceReference: 'SYN-ACTIVE-2026-A',
        );

        $operator = $this->createAssessmentsOperator();
        $operator->grantPermission(Permission::ManageFinanceSchedules);

        foreach ([$futureSchedule, $expiredSchedule] as $outOfWindowSchedule) {
            $this->actingAs($operator)
                ->postJson('/staff/finance/assessments/preview', [
                    'fee_schedule_id' => (string) $outOfWindowSchedule->id,
                    'target_mode' => 'cohort',
                    'membership_classification_id' => (string) $regular->id,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors('fee_schedule_id');

            $this->actingAs($operator)
                ->from('/staff/finance/assessments')
                ->post('/staff/finance/assessments', [
                    'fee_schedule_id' => (string) $outOfWindowSchedule->id,
                    'target_mode' => 'individual',
                    'member_id' => (string) $member->id,
                ])
                ->assertRedirect('/staff/finance/assessments')
                ->assertSessionHasErrors('fee_schedule_id');
        }

        $this->assertSame(0, Obligation::query()->count());

        $preview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $currentSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk()
            ->assertJsonPath('canExecute', true)
            ->assertJsonPath('feeSchedule.effectiveFrom', '2026-03-15')
            ->assertJsonPath('feeSchedule.effectiveUntil', '2026-03-15')
            ->assertJsonPath('feeSchedule.evidenceReference', 'SYN-ACTIVE-2026-A');

        $currentSchedule->update(['evidence_reference' => 'SYN-ACTIVE-2026-B']);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $currentSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
                'preview_fingerprint' => (string) $preview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('preview_fingerprint');

        $this->assertSame(0, Obligation::query()->count());

        $refreshedPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $currentSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk()
            ->assertJsonPath('canExecute', true);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $currentSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
                'preview_fingerprint' => (string) $refreshedPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();

        $obligation = Obligation::query()->where('member_id', $member->id)->sole();
        $this->assertSame('1700.00', $obligation->amount_owed->toDecimalString());
        $this->assertSame('SYN-ACTIVE-2026-B', $obligation->original_schedule_snapshot['evidenceReference'] ?? null);
        $this->assertSame('2026-03-15', $obligation->original_schedule_snapshot['effectiveFrom'] ?? null);
    }

    public function test_unsupported_officer_overlaps_are_held_out_of_automatic_cohort_and_refused_on_targeted_past_president_schedules(): void
    {
        $regular = MembershipClassification::activeDefault();
        $life = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);
        $emeritus = MembershipClassification::factory()->create([
            'name' => 'Emeritus Member',
            'is_active' => true,
            'is_default' => false,
        ]);
        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $cleanRegularPp = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Clean',
            'last_name' => 'RegPP',
            'designations' => [SocietyDesignation::PastPresident->value],
        ]);
        $overlapRegularPpOfficer = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Overlap',
            'last_name' => 'RegPPOfficer',
            'designations' => [SocietyDesignation::PastPresident->value, SocietyDesignation::Officer->value],
        ]);
        $plainRegular = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Plain',
            'last_name' => 'Regular',
            'designations' => [],
        ]);
        $lifeOfficer = Member::factory()->forClassification($life)->create([
            'first_name' => 'Overlap',
            'last_name' => 'LifeOfficer',
            'designations' => [SocietyDesignation::Officer->value],
        ]);
        $emeritusOfficer = Member::factory()->forClassification($emeritus)->create([
            'first_name' => 'Overlap',
            'last_name' => 'EmeritusOfficer',
            'designations' => [SocietyDesignation::Officer->value],
        ]);

        $regularPpSchedule = $this->createScheduleWithComponents(
            $fy,
            'Regular Past President FY 2025-2026',
            FeeScheduleKind::AnnualDues,
            $regular,
            SocietyDesignation::PastPresident->value,
            [
                'ruleLabel' => 'Past President ACMS Exemption',
                'notes' => 'ACMS dues exempt.',
                'exemptComponents' => [FeeScheduleComponentType::AcmsDues->value],
            ],
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '1500.00', false],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '0.00', true],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '200.00', false],
            ],
        );

        $lifeSchedule = $this->createScheduleWithComponents(
            $fy,
            'Life Member FY 2025-2026',
            FeeScheduleKind::AnnualDues,
            $life,
            null,
            [
                'ruleLabel' => 'Life Member PMA Exemption',
                'notes' => 'PMA dues exempt.',
                'exemptComponents' => [FeeScheduleComponentType::PmaDues->value],
            ],
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '0.00', true],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '900.00', false],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '500.00', false],
            ],
        );

        $emeritusSchedule = $this->createScheduleWithComponents(
            $fy,
            'Emeritus Member FY 2025-2026',
            FeeScheduleKind::AnnualDues,
            $emeritus,
            null,
            [
                'ruleLabel' => 'Emeritus Member PMA and ACMS Exemption',
                'notes' => 'PMA and ACMS dues exempt.',
                'exemptComponents' => [
                    FeeScheduleComponentType::PmaDues->value,
                    FeeScheduleComponentType::AcmsDues->value,
                ],
            ],
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '0.00', true],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '0.00', true],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '200.00', false],
            ],
        );

        $operator = $this->createAssessmentsOperator();

        $ppCohortPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $regularPpSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk();

        $ppCohortPreview
            ->assertJsonPath('eligibleMemberCount', 1)
            ->assertJsonPath('eligibleMemberIds', [(string) $cleanRegularPp->id])
            ->assertJsonPath('heldByGate04Count', 1)
            ->assertJsonPath('heldByGate04Members.0.memberId', (string) $overlapRegularPpOfficer->id)
            ->assertJsonPath('heldByGate04Members.0.reasonCode', 'unsupported_officer_overlap')
            ->assertJsonPath('canExecute', true);

        $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $lifeSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $life->id,
            ])
            ->assertOk()
            ->assertJsonPath('eligibleMemberCount', 0)
            ->assertJsonPath('heldByGate04Count', 1)
            ->assertJsonPath('heldByGate04Members.0.memberId', (string) $lifeOfficer->id)
            ->assertJsonPath('canExecute', false);

        $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $emeritusSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $emeritus->id,
            ])
            ->assertOk()
            ->assertJsonPath('eligibleMemberCount', 0)
            ->assertJsonPath('heldByGate04Count', 1)
            ->assertJsonPath('heldByGate04Members.0.memberId', (string) $emeritusOfficer->id)
            ->assertJsonPath('canExecute', false);

        $blockedBatchOverlap = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $regularPpSchedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $cleanRegularPp->id, (string) $overlapRegularPpOfficer->id],
            ])
            ->assertOk();

        $blockedBatchOverlap
            ->assertJsonPath('canExecute', false)
            ->assertJsonPath('heldByGate04Count', 1)
            ->assertJsonPath('heldByGate04Members.0.memberId', (string) $overlapRegularPpOfficer->id);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $regularPpSchedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $cleanRegularPp->id, (string) $overlapRegularPpOfficer->id],
                'preview_fingerprint' => (string) $blockedBatchOverlap->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('assessment');

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $regularPpSchedule->id,
                'target_mode' => 'individual',
                'member_id' => (string) $overlapRegularPpOfficer->id,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('assessment');

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $regularPpSchedule->id,
                'target_mode' => 'individual',
                'member_id' => (string) $plainRegular->id,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('assessment');

        $this->assertSame(0, Obligation::query()->count());
    }

    public function test_transfers_retrospective_changes_conflicting_fy_assessments_and_q17_reviews_are_kept_out_of_automatic_assignment_without_rewriting_existing_obligations(): void
    {
        $regular = MembershipClassification::activeDefault();
        $life = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);
        $fy2024 = FiscalYear::factory()->forStartYear(2024)->create(['label' => 'FY 2024-2025']);
        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $staffActor = User::factory()->create(['member_id' => null]);
        $staffActor->grantPermission(Permission::ManageFinanceAssessments);
        $staffActor->grantPermission(Permission::ManageMembers);

        $cleanLife = Member::factory()->forClassification($life)->create([
            'first_name' => 'Clean',
            'last_name' => 'LifeMember',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);

        $retroChangedLife = Member::factory()->forClassification($life)->create([
            'first_name' => 'Retro',
            'last_name' => 'MidYearChange',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);
        MemberAdminEvent::query()->create([
            'actor_user_id' => $staffActor->id,
            'member_id' => $retroChangedLife->id,
            'event_type' => MemberAdminEventType::Updated,
            'occurred_at' => CarbonImmutable::parse('2025-09-10 09:00:00', 'Asia/Manila')->utc(),
            'changed_fields' => ['membership_classification_id'],
            'prior_values' => ['membership_classification_id' => $regular->id, 'membership_classification' => 'Regular Member'],
            'new_values' => ['membership_classification_id' => $life->id, 'membership_classification' => 'Life Member'],
            'external_approval_reference' => 'SYN-MIDYEAR-TRANSFER-01',
            'change_reason' => 'Mid-year classification transition.',
            'is_protected_change' => true,
        ]);

        $transferMember = Member::factory()->forClassification($life)->create([
            'first_name' => 'Transfer',
            'last_name' => 'ChapterMember',
            'historical_classification' => 'Regular Member',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);

        $alreadyAssessedRegularThenLife = Member::factory()->forClassification($life)->create([
            'first_name' => 'Conflict',
            'last_name' => 'ExistingFyDues',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);

        $regularSchedule = $this->createScheduleWithComponents(
            $fy2025,
            'Regular Annual Dues FY 2025-2026',
            FeeScheduleKind::AnnualDues,
            $regular,
            null,
            null,
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '1500.00', false],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '900.00', false],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '500.00', false],
            ],
        );
        $lifeSchedule = $this->createScheduleWithComponents(
            $fy2025,
            'Life Annual Dues FY 2025-2026',
            FeeScheduleKind::AnnualDues,
            $life,
            null,
            [
                'ruleLabel' => 'Life Member PMA Exemption',
                'notes' => 'PMA dues exempt.',
                'exemptComponents' => [FeeScheduleComponentType::PmaDues->value],
            ],
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '0.00', true],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '900.00', false],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '500.00', false],
            ],
        );

        $existingObligation = Obligation::factory()->create([
            'member_id' => $alreadyAssessedRegularThenLife->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'fee_schedule_id' => $regularSchedule->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'needs_review' => true,
            'review_flagged_at' => CarbonImmutable::parse('2025-10-01 00:00:00', 'UTC'),
            'review_flag_reason' => 'Member classification changed; review assessment.',
        ]);

        $lifePreview = $this->actingAs($staffActor)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $lifeSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $life->id,
            ])
            ->assertOk();

        $lifePreview
            ->assertJsonPath('eligibleMemberCount', 1)
            ->assertJsonPath('eligibleMemberIds', [(string) $cleanLife->id])
            ->assertJsonPath('heldByGate04Count', 3)
            ->assertJsonPath('totalNewAmount', '1400.00')
            ->assertJsonPath('canExecute', true);

        $heldReasonsByMemberId = collect($lifePreview->json('heldByGate04Members'))
            ->keyBy('memberId')
            ->map(static fn (array $item): string => $item['reasonCode'])
            ->all();

        $this->assertSame('retrospective_or_midyear_change', $heldReasonsByMemberId[(string) $retroChangedLife->id] ?? null);
        $this->assertSame('member_transfer_hold', $heldReasonsByMemberId[(string) $transferMember->id] ?? null);
        $this->assertContains($heldReasonsByMemberId[(string) $alreadyAssessedRegularThenLife->id] ?? null, [
            'conflicting_fiscal_year_assessment',
            'pending_q17_review',
        ]);

        $this->actingAs($staffActor)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $lifeSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $life->id,
                'preview_fingerprint' => (string) $lifePreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHas('status', 'Assigned 1 dues assessment.');

        $this->assertSame(1, Obligation::query()->where('member_id', $cleanLife->id)->count());
        $this->assertSame(0, Obligation::query()->where('member_id', $retroChangedLife->id)->count());
        $this->assertSame(0, Obligation::query()->where('member_id', $transferMember->id)->count());

        $existingObligation->refresh();
        $this->assertSame('2900.00', $existingObligation->amount_owed->toDecimalString());
        $this->assertSame('2900.00', $existingObligation->original_amount_owed->toDecimalString());
        $this->assertTrue($existingObligation->needs_review);
        $this->assertSame(1, Obligation::query()->where('member_id', $alreadyAssessedRegularThenLife->id)->count());

        $this->actingAs($staffActor)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $lifeSchedule->id,
                'target_mode' => 'individual',
                'member_id' => (string) $alreadyAssessedRegularThenLife->id,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('assessment');

        $this->assertSame(1, Obligation::query()->where('member_id', $alreadyAssessedRegularThenLife->id)->count());

        $freshNewRegular = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Fresh',
            'last_name' => 'Enrollee',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);
        $returningRegular = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Returning',
            'last_name' => 'ExistingMember',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);
        Obligation::factory()->create([
            'member_id' => $returningRegular->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $newMemberSchedule = $this->createScheduleWithComponents(
            $fy2025,
            'Ordinary New Member FY 2025-2026',
            FeeScheduleKind::NewMember,
            $regular,
            null,
            null,
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '1500.00', false],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '900.00', false],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '500.00', false],
                [FeeScheduleComponentType::AdditionalFee, 'Induction Fee', '500.00', false],
            ],
        );

        $newCohortPreview = $this->actingAs($staffActor)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $newMemberSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk();

        $newCohortPreview
            ->assertJsonPath('eligibleMemberCount', 1)
            ->assertJsonPath('eligibleMemberIds', [(string) $freshNewRegular->id])
            ->assertJsonPath('heldByGate04Count', 1)
            ->assertJsonPath('heldByGate04Members.0.memberId', (string) $returningRegular->id)
            ->assertJsonPath('heldByGate04Members.0.reasonCode', 'existing_member_not_new_enrolment')
            ->assertJsonPath('totalNewAmount', '3400.00')
            ->assertJsonPath('canExecute', true);
    }

    public function test_designation_drift_mixed_schedules_and_zero_partial_writes_are_enforced_with_preserved_original_components(): void
    {
        $regular = MembershipClassification::activeDefault();
        $life = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);
        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $ppMemberA = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Hector',
            'last_name' => 'Alpha',
            'standing' => MemberStanding::Active,
            'designations' => [SocietyDesignation::PastPresident->value],
        ]);
        $ppMemberB = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Irene',
            'last_name' => 'Beta',
            'standing' => MemberStanding::Active,
            'designations' => [SocietyDesignation::PastPresident->value],
        ]);
        $plainMember = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Jorge',
            'last_name' => 'Gamma',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);
        $lifeMember = Member::factory()->forClassification($life)->create([
            'first_name' => 'Karen',
            'last_name' => 'Delta',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);

        $regularSchedule = $this->createScheduleWithComponents(
            $fy,
            'Regular Annual Dues FY 2025-2026',
            FeeScheduleKind::AnnualDues,
            $regular,
            null,
            null,
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '1500.00', false],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '900.00', false],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '500.00', false],
            ],
        );
        $ppSchedule = $this->createScheduleWithComponents(
            $fy,
            'Regular Past President FY 2025-2026',
            FeeScheduleKind::AnnualDues,
            $regular,
            SocietyDesignation::PastPresident->value,
            [
                'ruleLabel' => 'Past President ACMS Exemption',
                'notes' => 'ACMS dues exempt.',
                'exemptComponents' => [FeeScheduleComponentType::AcmsDues->value],
            ],
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '1500.00', false],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '0.00', true],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '200.00', false],
            ],
        );
        $mixedSpecialSchedule = $this->createScheduleWithComponents(
            $fy,
            'Mixed Past President Special Assessment FY 2025-2026',
            FeeScheduleKind::SpecialAssessment,
            $regular,
            SocietyDesignation::PastPresident->value,
            [
                'ruleLabel' => 'Past President Mixed Special Waiver',
                'notes' => 'ACMS dues exempt while convention levy applies.',
                'exemptComponents' => [FeeScheduleComponentType::AcmsDues->value],
            ],
            [
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '0.00', true],
                [FeeScheduleComponentType::AdditionalFee, 'Convention Levy', '350.00', false],
            ],
        );

        $operator = $this->createAssessmentsOperator();
        $operator->grantPermission(Permission::ManageMembers);

        $ppCohortPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $ppSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk()
            ->assertJsonPath('eligibleMemberCount', 2)
            ->assertJsonPath('totalNewAmount', '3400.00')
            ->assertJsonPath('canExecute', true);

        $ppMemberB->update([
            'designations' => [SocietyDesignation::PastPresident->value, SocietyDesignation::Officer->value],
        ]);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $ppSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
                'preview_fingerprint' => (string) $ppCohortPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('preview_fingerprint');

        $this->assertSame(0, Obligation::query()->count());

        $plainBatchPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $regularSchedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $plainMember->id],
            ])
            ->assertOk()
            ->assertJsonPath('canExecute', true);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $ppSchedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $plainMember->id],
                'preview_fingerprint' => (string) $plainBatchPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('preview_fingerprint');

        $plainMember->update(['designations' => [SocietyDesignation::PastPresident->value]]);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $regularSchedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $plainMember->id],
                'preview_fingerprint' => (string) $plainBatchPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('preview_fingerprint');

        $this->assertSame(0, Obligation::query()->count());

        $mixedClassificationBatch = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $regularSchedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $plainMember->id, (string) $lifeMember->id],
            ])
            ->assertOk()
            ->assertJsonPath('canExecute', false)
            ->assertJsonPath('excludedByClassificationCount', 1);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $regularSchedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $plainMember->id, (string) $lifeMember->id],
                'preview_fingerprint' => (string) $mixedClassificationBatch->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('assessment');

        $this->assertSame(0, Obligation::query()->count());

        $mixedSpecialPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $mixedSpecialSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk()
            ->assertJsonPath('eligibleMemberCount', 2)
            ->assertJsonPath('heldByGate04Count', 1)
            ->assertJsonPath('totalNewAmount', '700.00')
            ->assertJsonPath('canExecute', true);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $mixedSpecialSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
                'preview_fingerprint' => (string) $mixedSpecialPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();

        $assignedMixed = Obligation::query()->where('member_id', $ppMemberA->id)->sole();
        $originalBreakdown = $assignedMixed->original_component_breakdown;
        $originalExemption = $assignedMixed->original_exemption_basis;
        $originalSnapshot = $assignedMixed->original_schedule_snapshot;

        $this->actingAs($operator)
            ->patch("/staff/members/{$ppMemberA->id}", [
                'first_name' => $ppMemberA->first_name,
                'last_name' => $ppMemberA->last_name,
                'membership_classification_id' => $life->id,
                'designations' => [SocietyDesignation::PastPresident->value],
                'standing' => MemberStanding::Active->value,
                'external_approval_reference' => 'SYN-Q17-NO-REWRITE-01',
                'change_reason' => 'Approved classification transition without rewriting original obligation.',
            ])
            ->assertSessionHasNoErrors();

        $assignedMixed->refresh();
        $this->assertTrue($assignedMixed->needs_review);
        $this->assertSame('350.00', $assignedMixed->amount_owed->toDecimalString());
        $this->assertSame('350.00', $assignedMixed->original_amount_owed->toDecimalString());
        $this->assertSame($originalBreakdown, $assignedMixed->original_component_breakdown);
        $this->assertSame($originalBreakdown, $assignedMixed->component_breakdown);
        $this->assertSame($originalExemption, $assignedMixed->original_exemption_basis);
        $this->assertSame($originalSnapshot, $assignedMixed->original_schedule_snapshot);
    }

    public function test_exemptions_and_confirmed_allocations_reconcile_across_p3_cogs_eligibility_and_fr03_without_releasing_certificates(): void
    {
        Storage::fake('payment_proofs');

        $regular = MembershipClassification::activeDefault();
        $waivedClass = MembershipClassification::factory()->create([
            'name' => 'Documented Exempt Classification',
            'is_active' => true,
            'is_default' => false,
        ]);
        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $regularPp = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Lorna',
            'last_name' => 'PastPres',
            'standing' => MemberStanding::Active,
            'designations' => [SocietyDesignation::PastPresident->value],
        ]);
        $zeroMember = Member::factory()->forClassification($waivedClass)->create([
            'first_name' => 'Mario',
            'last_name' => 'ZeroExempt',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);

        $ppSchedule = $this->createScheduleWithComponents(
            $fy,
            'Regular Past President FY 2025-2026',
            FeeScheduleKind::AnnualDues,
            $regular,
            SocietyDesignation::PastPresident->value,
            [
                'ruleLabel' => 'Past President ACMS Exemption',
                'notes' => 'ACMS exempt; PMA and Mutual Aid due.',
                'exemptComponents' => [FeeScheduleComponentType::AcmsDues->value],
            ],
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '1500.00', false],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '0.00', true],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '200.00', false],
            ],
        );

        $zeroSchedule = $this->createScheduleWithComponents(
            $fy,
            'Documented Full Exemption FY 2025-2026',
            FeeScheduleKind::AnnualDues,
            $waivedClass,
            null,
            [
                'ruleLabel' => 'Documented Full Dues Waiver',
                'notes' => 'Authorized zero-dues waiver.',
                'exemptComponents' => [
                    FeeScheduleComponentType::PmaDues->value,
                    FeeScheduleComponentType::AcmsDues->value,
                    FeeScheduleComponentType::MutualAidDues->value,
                ],
            ],
            [
                [FeeScheduleComponentType::PmaDues, 'PMA Dues', '0.00', true],
                [FeeScheduleComponentType::AcmsDues, 'ACMS Dues', '0.00', true],
                [FeeScheduleComponentType::MutualAidDues, 'Mutual Aid Dues', '0.00', true],
            ],
        );

        $operator = $this->createAssessmentsOperator();
        $operator->grantPermission(Permission::SubmitPaymentsOnBehalf);
        $operator->grantPermission(Permission::VerifyPayments);

        $this->assignCohortViaPreview($operator, $ppSchedule, $regular->id, expectedEligibleCount: 1, expectedTotal: '1700.00');
        $this->assignCohortViaPreview($operator, $zeroSchedule, $waivedClass->id, expectedEligibleCount: 1, expectedTotal: '0.00');

        $ppObligation = Obligation::query()->where('member_id', $regularPp->id)->sole();
        $zeroObligation = Obligation::query()->where('member_id', $zeroMember->id)->sole();

        [$zeroDisplayState] = MultiYearReviewAid::derivePaymentState($zeroObligation, []);
        $this->assertSame(MemberObligationDisplayStatus::NoPaymentDue, $zeroDisplayState);

        $currentManilaMonth = ManilaReportMonth::fromYearMonth(
            CarbonImmutable::now(ManilaReportMonth::TIMEZONE)->format('Y-m'),
        );
        $fr03Before = app(MonthlyOutstandingObligationsQuery::class)->execute($currentManilaMonth);
        $this->assertSame(1, $fr03Before['summary']['totalUnsettledCount']);
        $this->assertSame('1700.00', $fr03Before['summary']['totalUnsettledAmountTotal']);

        $cogsEvaluator = app(EvaluateCogsEligibility::class);
        $zeroEval = $cogsEvaluator->evaluate($zeroMember, $fy);
        $this->assertSame(
            CogsEligibilityFindingState::Satisfied,
            $zeroEval->finding(CogsEligibilityCheckCode::PeriodDues)->state,
        );
        $this->assertSame(
            'documented_exemption',
            $zeroEval->finding(CogsEligibilityCheckCode::PeriodDues)->reasonCode,
        );

        $ppEvalBefore = $cogsEvaluator->evaluate($regularPp, $fy);
        $this->assertSame(
            CogsEligibilityFindingState::Unsatisfied,
            $ppEvalBefore->finding(CogsEligibilityCheckCode::PeriodDues)->state,
        );

        $submission = app(SubmitPaymentProof::class)->execute(
            actor: $operator,
            member: $regularPp,
            submittedByRole: PaymentSubmitterRole::StaffOnBehalf,
            submittedAmount: Money::fromDecimalString('1700.00'),
            transferDate: CarbonImmutable::now(ManilaReportMonth::TIMEZONE),
            obligationIds: [$ppObligation->id],
            proofFile: UploadedFile::fake()->image('proof-pp.png', 600, 400),
        );

        $currentAttempt = $submission->currentAttempt()->firstOrFail();

        app(ConfirmPaymentSubmission::class)->execute(
            actor: $operator,
            submission: $submission,
            paymentReviewAttemptId: $currentAttempt->id,
            allocations: [
                [
                    'obligation_id' => $ppObligation->id,
                    'allocated_amount' => Money::fromDecimalString('1700.00'),
                ],
            ],
            decisionNotes: 'Confirmed exact Past President dues transfer.',
        );

        $fr03After = app(MonthlyOutstandingObligationsQuery::class)->execute($currentManilaMonth);
        $this->assertSame(0, $fr03After['summary']['totalUnsettledCount']);
        $this->assertSame('0.00', $fr03After['summary']['totalUnsettledAmountTotal']);

        $ppEvalAfter = $cogsEvaluator->evaluate($regularPp, $fy);
        $this->assertSame(
            CogsEligibilityFindingState::Satisfied,
            $ppEvalAfter->finding(CogsEligibilityCheckCode::PeriodDues)->state,
        );
        $this->assertSame(
            'paid_in_full',
            $ppEvalAfter->finding(CogsEligibilityCheckCode::PeriodDues)->reasonCode,
        );
        $this->assertSame(
            CogsEligibilityFindingState::Satisfied,
            $ppEvalAfter->finding(CogsEligibilityCheckCode::ApprovedPaymentProofs)->state,
        );

        $this->assertSame(0, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateRelease::query()->count());
    }

    /**
     * @param  array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null  $exemptionMetadata
     * @param  list<array{0: FeeScheduleComponentType, 1: string, 2: string, 3: bool}>  $components
     */
    private function createScheduleWithComponents(
        FiscalYear $fiscalYear,
        string $name,
        FeeScheduleKind $kind,
        MembershipClassification $classification,
        ?string $targetDesignation,
        ?array $exemptionMetadata,
        array $components,
        ?string $effectiveFrom = null,
        ?string $effectiveUntil = null,
        ?string $evidenceReference = null,
    ): FeeSchedule {
        $totalMinor = 0;

        foreach ($components as $component) {
            $totalMinor += (int) round(((float) $component[2]) * 100);
        }

        $schedule = FeeSchedule::factory()->create([
            'name' => $name,
            'kind' => $kind,
            'fiscal_year_id' => $fiscalYear->id,
            'membership_classification_id' => $classification->id,
            'target_designation' => $targetDesignation,
            'nominal_total' => number_format($totalMinor / 100, 2, '.', ''),
            'exemption_metadata' => $exemptionMetadata,
            'effective_from' => $effectiveFrom,
            'effective_until' => $effectiveUntil,
            'evidence_reference' => $evidenceReference,
            'is_active' => true,
            'deactivated_at' => null,
        ]);

        foreach ($components as $index => $component) {
            FeeScheduleComponent::factory()->create([
                'fee_schedule_id' => $schedule->id,
                'component_type' => $component[0],
                'label' => $component[1],
                'amount' => $component[2],
                'is_exempt' => $component[3],
                'sort_order' => $index,
            ]);
        }

        return $schedule;
    }

    /**
     * @param  list<int>  $memberIds
     */
    private function assignBatchViaPreview(User $operator, FeeSchedule $schedule, array $memberIds): void
    {
        $preview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'batch',
                'member_ids' => array_map(static fn (int $id): string => (string) $id, $memberIds),
            ])
            ->assertOk();

        $preview->assertJsonPath('canExecute', true);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'batch',
                'member_ids' => array_map(static fn (int $id): string => (string) $id, $memberIds),
                'preview_fingerprint' => (string) $preview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();
    }

    private function assignCohortViaPreview(
        User $operator,
        FeeSchedule $schedule,
        int $classificationId,
        int $expectedEligibleCount,
        string $expectedTotal,
    ): void {
        $preview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $classificationId,
            ])
            ->assertOk();

        $preview
            ->assertJsonPath('eligibleMemberCount', $expectedEligibleCount)
            ->assertJsonPath('totalNewAmount', $expectedTotal)
            ->assertJsonPath('canExecute', true);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $classificationId,
                'preview_fingerprint' => (string) $preview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();
    }

    private function createAssessmentsOperator(): User
    {
        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        return $operator;
    }
}
