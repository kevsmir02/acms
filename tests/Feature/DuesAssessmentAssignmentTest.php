<?php

namespace Tests\Feature;

use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\MemberStanding;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\Permission;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleComponent;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DuesAssessmentAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_assessment_and_obligation_routes_deny_guests_members_outsiders_and_staff_without_assessments_permission(): void
    {
        $member = Member::factory()->create();
        $schedule = $this->createActiveAnnualSchedule();
        $existingObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'fee_schedule_id' => $schedule->id,
            'fiscal_year_id' => $schedule->fiscal_year_id,
        ]);

        $designatedMember = Member::factory()->create([
            'membership_classification' => 'Life Member - Past President',
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberAccount = User::factory()->forMember($designatedMember)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $otherStaff = User::factory()->create(['member_id' => null]);
        $otherStaff->grantPermission(Permission::BrowseRoster);
        $otherStaff->grantPermission(Permission::ManageClassifications);
        $otherStaff->grantPermission(Permission::ManageMembers);
        $otherStaff->grantPermission(Permission::ManageFinanceSchedules);

        $payload = [
            'fee_schedule_id' => (string) $schedule->id,
            'target_mode' => 'individual',
            'member_id' => (string) $member->id,
        ];

        $this->get('/staff/finance/assessments')->assertRedirect('/login');
        $this->post('/staff/finance/assessments', $payload)->assertRedirect('/login');

        foreach ([$memberAccount, $outsider, $otherStaff] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->get('/staff/finance/assessments')
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->post('/staff/finance/assessments', $payload)
                ->assertForbidden();
        }

        $this->assertSame(1, Obligation::query()->count());
        $this->assertDatabaseHas('obligations', ['id' => $existingObligation->id]);
    }

    public function test_authorized_staff_assigns_individual_new_member_assessment_with_exact_centavo_total_and_immutable_snapshots(): void
    {
        $regular = MembershipClassification::activeDefault();
        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $schedule = FeeSchedule::factory()->create([
            'name' => 'New Member FY 2025-2026',
            'description' => 'Annual dues plus induction charge.',
            'kind' => FeeScheduleKind::NewMember,
            'fiscal_year_id' => $fy2025->id,
            'membership_classification_id' => $regular->id,
            'nominal_total' => '3250.00',
            'exemption_metadata' => [
                'ruleLabel' => 'Standard New Member',
                'notes' => 'No component exemptions.',
                'exemptComponents' => [],
            ],
            'is_active' => true,
            'deactivated_at' => null,
        ]);

        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => '1500.10',
            'is_exempt' => false,
            'sort_order' => 0,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::AcmsDues,
            'label' => 'ACMS Dues',
            'amount' => '900.20',
            'is_exempt' => false,
            'sort_order' => 1,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::MutualAidDues,
            'label' => 'Mutual Aid Dues',
            'amount' => '500.05',
            'is_exempt' => false,
            'sort_order' => 2,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::AdditionalFee,
            'label' => 'Induction Fee',
            'amount' => '349.65',
            'is_exempt' => false,
            'sort_order' => 3,
        ]);

        $member = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'designations' => ['Officer'],
        ]);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        $queries = [];
        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'individual',
                'member_id' => (string) $member->id,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHas('status', 'Assigned 1 dues assessment.');

        $this->assertTrue(
            collect($queries)->contains(
                static fn (string $sql): bool => str_contains($sql, 'from "members"')
                    && str_contains($sql, 'order by "id" asc')
                    && str_contains($sql, 'for update'),
            ),
        );

        $obligation = Obligation::query()->where('member_id', $member->id)->firstOrFail();

        $this->assertSame(ObligationKind::NewMember, $obligation->obligation_kind);
        $this->assertSame(ObligationStatus::Active, $obligation->status);
        $this->assertSame($fy2025->id, $obligation->fiscal_year_id);
        $this->assertSame($schedule->id, $obligation->fee_schedule_id);
        $this->assertSame($operator->id, $obligation->assigned_by_user_id);
        $this->assertSame('3250.00', $obligation->original_amount_owed->toDecimalString());
        $this->assertSame('3250.00', $obligation->amount_owed->toDecimalString());
        $this->assertNotNull($obligation->assigned_at);
        $this->assertFalse($obligation->assigned_date_unknown);
        $this->assertFalse($obligation->needs_review);
        $this->assertCount(4, $obligation->original_component_breakdown ?? []);
        $this->assertSame('pma_dues', $obligation->original_component_breakdown[0]['componentType']);
        $this->assertSame('1500.10', $obligation->original_component_breakdown[0]['amount']);
        $this->assertSame('additional_fee', $obligation->original_component_breakdown[3]['componentType']);
        $this->assertSame('Induction Fee', $obligation->original_component_breakdown[3]['label']);
        $this->assertSame('349.65', $obligation->original_component_breakdown[3]['amount']);
        $this->assertSame('New Member FY 2025-2026', $obligation->original_schedule_snapshot['name'] ?? null);
        $this->assertSame((string) $regular->id, $obligation->original_member_classification_snapshot['membershipClassificationId'] ?? null);
        $this->assertSame(['Officer'], $obligation->original_member_classification_snapshot['designations'] ?? null);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'individual',
                'member_id' => (string) $member->id,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('assessment');

        $this->assertSame(1, Obligation::query()->where('member_id', $member->id)->count());

        $this->actingAs($operator)
            ->get('/staff/finance/assessments')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/assessments/index')
                ->has('obligations', 1)
                ->where('obligations.0.id', (string) $obligation->id)
                ->where('obligations.0.amountOwed', '3250.00')
                ->where('obligations.0.originalAmountOwed', '3250.00')
                ->where('obligations.0.obligationKind', 'new_member')
                ->has('obligations.0.componentBreakdown', 4)
            );
    }

    public function test_selected_batch_and_active_classification_cohort_assignments_are_atomic_and_exclude_inactive_members(): void
    {
        $regular = MembershipClassification::activeDefault();
        $life = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $regularActiveA = Member::factory()->forClassification($regular)->create(['standing' => MemberStanding::Active]);
        $regularActiveB = Member::factory()->forClassification($regular)->create(['standing' => MemberStanding::Active]);
        $regularInactive = Member::factory()->forClassification($regular)->create(['standing' => MemberStanding::Inactive]);
        $regularResigned = Member::factory()->forClassification($regular)->create(['standing' => MemberStanding::Resigned]);
        $lifeActive = Member::factory()->forClassification($life)->create(['standing' => MemberStanding::Active]);

        $fySchedule = $this->createActiveAnnualSchedule($regular);
        $nonFySchedule = FeeSchedule::factory()->create([
            'name' => 'General Facility Levy',
            'kind' => FeeScheduleKind::SpecialAssessment,
            'fiscal_year_id' => null,
            'membership_classification_id' => null,
            'nominal_total' => '450.25',
            'is_active' => true,
            'deactivated_at' => null,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $nonFySchedule->id,
            'component_type' => FeeScheduleComponentType::AdditionalFee,
            'label' => 'Facility Levy',
            'amount' => '450.25',
            'is_exempt' => false,
            'sort_order' => 0,
        ]);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        $cohortPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $fySchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk();

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $fySchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
                'preview_fingerprint' => (string) $cohortPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHas('status', 'Assigned 2 dues assessments.');

        $assignedMemberIds = Obligation::query()
            ->where('fee_schedule_id', $fySchedule->id)
            ->orderBy('member_id')
            ->pluck('member_id')
            ->all();

        $this->assertSame([$regularActiveA->id, $regularActiveB->id], $assignedMemberIds);
        $this->assertDatabaseMissing('obligations', ['member_id' => $regularInactive->id]);
        $this->assertDatabaseMissing('obligations', ['member_id' => $regularResigned->id]);
        $this->assertDatabaseMissing('obligations', ['member_id' => $lifeActive->id]);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $nonFySchedule->id,
                'target_mode' => 'individual',
                'member_id' => (string) $regularActiveA->id,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();

        $blockedBatchPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $nonFySchedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $lifeActive->id, (string) $regularActiveA->id, (string) $regularActiveB->id],
            ])
            ->assertOk();

        $blockedBatchPreview->assertJsonPath('canExecute', false);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $nonFySchedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $lifeActive->id, (string) $regularActiveA->id, (string) $regularActiveB->id],
                'preview_fingerprint' => (string) $blockedBatchPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('assessment');

        $this->assertSame(
            [$regularActiveA->id],
            Obligation::query()
                ->where('fee_schedule_id', $nonFySchedule->id)
                ->pluck('member_id')
                ->all(),
        );

        $cleanBatchPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $nonFySchedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $lifeActive->id, (string) $regularActiveB->id],
            ])
            ->assertOk();

        $cleanBatchPreview->assertJsonPath('canExecute', true);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $nonFySchedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $lifeActive->id, (string) $regularActiveB->id],
                'preview_fingerprint' => (string) $cleanBatchPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHas('status', 'Assigned 2 dues assessments.');

        $this->assertSame(
            3,
            Obligation::query()->where('fee_schedule_id', $nonFySchedule->id)->count(),
        );
    }

    public function test_editing_or_deactivating_fee_schedule_preserves_previously_assigned_obligations_and_blocks_new_assignments(): void
    {
        $regular = MembershipClassification::activeDefault();
        $schedule = $this->createActiveAnnualSchedule($regular);
        $memberA = Member::factory()->forClassification($regular)->create();
        $memberB = Member::factory()->forClassification($regular)->create();

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceSchedules);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        $this->actingAs($operator)
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'individual',
                'member_id' => (string) $memberA->id,
            ])
            ->assertSessionHasNoErrors();

        $obligation = Obligation::query()->where('member_id', $memberA->id)->firstOrFail();
        $originalSnapshot = $obligation->original_schedule_snapshot;
        $originalBreakdown = $obligation->original_component_breakdown;

        $this->actingAs($operator)
            ->patch("/staff/finance/fee-schedules/{$schedule->id}", [
                'name' => 'Renamed Regular Schedule',
                'description' => 'Updated rates.',
                'kind' => 'annual_dues',
                'fiscal_year_id' => (string) $schedule->fiscal_year_id,
                'membership_classification_id' => (string) $regular->id,
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '2500.00', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '1200.00', 'is_exempt' => false],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '800.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasNoErrors();

        $this->actingAs($operator)
            ->post("/staff/finance/fee-schedules/{$schedule->id}/deactivate")
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasNoErrors();

        $obligation->refresh();
        $this->assertSame('2900.00', $obligation->original_amount_owed->toDecimalString());
        $this->assertSame('2900.00', $obligation->amount_owed->toDecimalString());
        $this->assertSame($originalSnapshot, $obligation->original_schedule_snapshot);
        $this->assertSame($originalBreakdown, $obligation->original_component_breakdown);
        $this->assertSame($originalBreakdown, $obligation->component_breakdown);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'individual',
                'member_id' => (string) $memberB->id,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('fee_schedule_id');

        $this->assertDatabaseMissing('obligations', ['member_id' => $memberB->id]);
    }

    public function test_assigning_annual_dues_schedule_without_fiscal_year_is_refused_while_special_assessment_without_fiscal_year_succeeds(): void
    {
        $regular = MembershipClassification::activeDefault();
        $member = Member::factory()->forClassification($regular)->create(['standing' => MemberStanding::Active]);
        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        $yearlessAnnual = FeeSchedule::factory()->create([
            'name' => 'Legacy Yearless Annual Schedule',
            'kind' => FeeScheduleKind::AnnualDues,
            'fiscal_year_id' => null,
            'membership_classification_id' => $regular->id,
            'nominal_total' => '2900.00',
            'is_active' => true,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $yearlessAnnual->id,
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => '1500.00',
            'is_exempt' => false,
            'sort_order' => 0,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $yearlessAnnual->id,
            'component_type' => FeeScheduleComponentType::AcmsDues,
            'label' => 'ACMS Dues',
            'amount' => '900.00',
            'is_exempt' => false,
            'sort_order' => 1,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $yearlessAnnual->id,
            'component_type' => FeeScheduleComponentType::MutualAidDues,
            'label' => 'Mutual Aid Dues',
            'amount' => '500.00',
            'is_exempt' => false,
            'sort_order' => 2,
        ]);

        $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $yearlessAnnual->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fee_schedule_id');

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $yearlessAnnual->id,
                'target_mode' => 'individual',
                'member_id' => (string) $member->id,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('fee_schedule_id');

        $this->assertSame(0, Obligation::query()->count());
    }

    public function test_assessments_only_operator_lands_on_assessments_after_login_and_home(): void
    {
        $operator = User::factory()->create([
            'email' => 'assessments.only@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
            'member_id' => null,
        ]);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        $this->post('/login', [
            'email' => 'assessments.only@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ])->assertRedirect('/staff/finance/assessments');

        $this->actingAs($operator)
            ->get('/')
            ->assertRedirect('/staff/finance/assessments');
    }

    private function createActiveAnnualSchedule(?MembershipClassification $classification = null): FeeSchedule
    {
        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $schedule = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues FY 2025-2026',
            'kind' => FeeScheduleKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'membership_classification_id' => $classification?->id,
            'nominal_total' => '2900.00',
            'is_active' => true,
            'deactivated_at' => null,
        ]);

        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => '1500.00',
            'is_exempt' => false,
            'sort_order' => 0,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::AcmsDues,
            'label' => 'ACMS Dues',
            'amount' => '900.00',
            'is_exempt' => false,
            'sort_order' => 1,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::MutualAidDues,
            'label' => 'Mutual Aid Dues',
            'amount' => '500.00',
            'is_exempt' => false,
            'sort_order' => 2,
        ]);

        return $schedule;
    }
}
