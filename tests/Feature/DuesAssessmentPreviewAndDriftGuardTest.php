<?php

namespace Tests\Feature;

use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\MemberStanding;
use App\Enums\ObligationStatus;
use App\Enums\Permission;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleComponent;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DuesAssessmentPreviewAndDriftGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_endpoint_denies_guests_members_outsiders_and_staff_without_assessments_permission(): void
    {
        $regular = MembershipClassification::activeDefault();
        $schedule = $this->createAnnualSchedule($regular);

        $memberAccount = User::factory()->forMember(
            Member::factory()->forClassification($regular)->create(),
        )->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $otherStaff = User::factory()->create(['member_id' => null]);
        $otherStaff->grantPermission(Permission::BrowseRoster);
        $otherStaff->grantPermission(Permission::ManageFinanceSchedules);
        $otherStaff->grantPermission(Permission::VerifyPayments);

        $payload = [
            'fee_schedule_id' => (string) $schedule->id,
            'target_mode' => 'cohort',
            'membership_classification_id' => (string) $regular->id,
        ];

        $this->postJson('/staff/finance/assessments/preview', $payload)
            ->assertUnauthorized();

        foreach ([$memberAccount, $outsider, $otherStaff] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->postJson('/staff/finance/assessments/preview', $payload)
                ->assertForbidden();
        }
    }

    public function test_preview_endpoint_rejects_individual_target_mode(): void
    {
        $regular = MembershipClassification::activeDefault();
        $schedule = $this->createAnnualSchedule($regular);
        $member = Member::factory()->forClassification($regular)->create();
        $operator = $this->createAssessmentsOperator();

        $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'individual',
                'member_id' => (string) $member->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('target_mode');
    }

    public function test_cohort_preview_reports_exact_counts_exclusions_sums_and_matches_execution(): void
    {
        $regular = MembershipClassification::activeDefault();
        $life = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);
        $emptyClassification = MembershipClassification::factory()->create([
            'name' => 'Emeritus Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $activeA = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'standing' => MemberStanding::Active,
        ]);
        $activeB = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Ben',
            'last_name' => 'Santos',
            'standing' => MemberStanding::Active,
        ]);
        Member::factory()->forClassification($regular)->create([
            'standing' => MemberStanding::Inactive,
        ]);
        Member::factory()->forClassification($regular)->create([
            'standing' => MemberStanding::Resigned,
        ]);
        Member::factory()->forClassification($life)->create([
            'standing' => MemberStanding::Active,
        ]);
        Member::factory()->forClassification($emptyClassification)->create([
            'standing' => MemberStanding::Inactive,
        ]);

        $schedule = $this->createAnnualSchedule($regular, '1500.10', '900.05', '500.00', 2025);
        $emptySchedule = $this->createAnnualSchedule($emptyClassification, '1000.00', '500.00', '200.00', 2026);
        $operator = $this->createAssessmentsOperator();

        $zeroActiveResponse = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $emptySchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $emptyClassification->id,
            ])
            ->assertOk();

        $zeroActiveResponse
            ->assertJsonPath('matchingMemberCount', 1)
            ->assertJsonPath('activeMemberCount', 0)
            ->assertJsonPath('excludedByStandingCount', 1)
            ->assertJsonPath('eligibleMemberCount', 0)
            ->assertJsonPath('perMemberAmount', '1700.00')
            ->assertJsonPath('totalNewAmount', '0.00')
            ->assertJsonPath('canExecute', false);
        $this->assertNotEmpty($zeroActiveResponse->json('blockingReasons'));

        $cleanPreviewResponse = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk();

        $cleanPreviewResponse
            ->assertJsonPath('targetMode', 'cohort')
            ->assertJsonPath('feeSchedule.fiscalYearLabel', 'FY 2025-2026')
            ->assertJsonPath('targetClassification.name', 'Regular Member')
            ->assertJsonPath('matchingMemberCount', 4)
            ->assertJsonPath('activeMemberCount', 2)
            ->assertJsonPath('excludedByStandingCount', 2)
            ->assertJsonPath('excludedByClassificationCount', 0)
            ->assertJsonPath('duplicateCount', 0)
            ->assertJsonPath('eligibleMemberCount', 2)
            ->assertJsonPath('perMemberAmount', '2900.15')
            ->assertJsonPath('totalNewAmount', '5800.30')
            ->assertJsonPath('canExecute', true)
            ->assertJsonPath('blockingReasons', []);

        $fingerprint = (string) $cleanPreviewResponse->json('previewFingerprint');
        $this->assertSame(64, strlen($fingerprint));

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
                'preview_fingerprint' => $fingerprint,
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHas('status', 'Assigned 2 dues assessments.');

        $created = Obligation::query()->where('fee_schedule_id', $schedule->id)->orderBy('member_id')->get();
        $this->assertCount(2, $created);
        $this->assertSame([$activeA->id, $activeB->id], $created->pluck('member_id')->all());
        $this->assertSame('5800.30', number_format(
            $created->sum(static fn (Obligation $o): float => (float) $o->amount_owed->toDecimalString()),
            2,
            '.',
            '',
        ));

        $duplicatePreviewResponse = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk();

        $duplicatePreviewResponse
            ->assertJsonPath('matchingMemberCount', 4)
            ->assertJsonPath('activeMemberCount', 2)
            ->assertJsonPath('duplicateCount', 2)
            ->assertJsonPath('eligibleMemberCount', 0)
            ->assertJsonPath('totalNewAmount', '0.00')
            ->assertJsonPath('canExecute', false);
        $this->assertEqualsCanonicalizing(
            [$activeA->fullName(), $activeB->fullName()],
            $duplicatePreviewResponse->json('duplicateMemberNames'),
        );
    }

    public function test_batch_preview_distinguishes_classification_mismatches_duplicates_and_eligible_totals(): void
    {
        $regular = MembershipClassification::activeDefault();
        $life = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $regularA = Member::factory()->forClassification($regular)->create(['first_name' => 'Carlo', 'last_name' => 'Cruz']);
        $regularB = Member::factory()->forClassification($regular)->create(['first_name' => 'Dina', 'last_name' => 'Diaz']);
        $regularDuplicate = Member::factory()->forClassification($regular)->create(['first_name' => 'Eva', 'last_name' => 'Ramos']);
        $lifeMismatch = Member::factory()->forClassification($life)->create(['first_name' => 'Felix', 'last_name' => 'Torres']);

        $schedule = $this->createAnnualSchedule($regular, '1500.05', '900.10', '500.20', 2025);
        Obligation::factory()->create([
            'member_id' => $regularDuplicate->id,
            'fee_schedule_id' => $schedule->id,
            'fiscal_year_id' => $schedule->fiscal_year_id,
            'status' => ObligationStatus::Active,
        ]);

        $operator = $this->createAssessmentsOperator();

        $blockedBatch = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'batch',
                'member_ids' => [
                    (string) $regularA->id,
                    (string) $regularB->id,
                    (string) $regularDuplicate->id,
                    (string) $lifeMismatch->id,
                ],
            ])
            ->assertOk();

        $blockedBatch
            ->assertJsonPath('targetMode', 'batch')
            ->assertJsonPath('matchingMemberCount', 4)
            ->assertJsonPath('excludedByClassificationCount', 1)
            ->assertJsonPath('mismatchedMemberNames.0', $lifeMismatch->fullName())
            ->assertJsonPath('duplicateCount', 1)
            ->assertJsonPath('duplicateMemberNames.0', $regularDuplicate->fullName())
            ->assertJsonPath('eligibleMemberCount', 2)
            ->assertJsonPath('perMemberAmount', '2900.35')
            ->assertJsonPath('totalNewAmount', '5800.70')
            ->assertJsonPath('canExecute', false);
        $this->assertCount(2, $blockedBatch->json('blockingReasons'));

        $cleanBatch = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $regularB->id, (string) $regularA->id, (string) $regularA->id],
            ])
            ->assertOk();

        $cleanBatch
            ->assertJsonPath('matchingMemberCount', 2)
            ->assertJsonPath('excludedByClassificationCount', 0)
            ->assertJsonPath('duplicateCount', 0)
            ->assertJsonPath('eligibleMemberCount', 2)
            ->assertJsonPath('perMemberAmount', '2900.35')
            ->assertJsonPath('totalNewAmount', '5800.70')
            ->assertJsonPath('canExecute', true)
            ->assertJsonPath('blockingReasons', []);
    }

    public function test_batch_and_cohort_execution_reject_missing_preview_or_confirmation_while_individual_stays_unobstructed(): void
    {
        $regular = MembershipClassification::activeDefault();
        $memberA = Member::factory()->forClassification($regular)->create(['standing' => MemberStanding::Active]);
        $memberB = Member::factory()->forClassification($regular)->create(['standing' => MemberStanding::Active]);
        $schedule = $this->createAnnualSchedule($regular);
        $operator = $this->createAssessmentsOperator();

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors(['preview_fingerprint', 'confirmed_preview']);

        $cohortPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk();

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
                'preview_fingerprint' => (string) $cohortPreview->json('previewFingerprint'),
                'confirmed_preview' => false,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('confirmed_preview');

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $memberA->id, (string) $memberB->id],
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors(['preview_fingerprint', 'confirmed_preview']);

        $this->assertSame(0, Obligation::query()->count());

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'individual',
                'member_id' => (string) $memberA->id,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Assigned 1 dues assessment.');

        $this->assertSame(1, Obligation::query()->where('member_id', $memberA->id)->count());
    }

    public function test_cohort_drift_refuses_stale_execution_when_member_added_or_reclassified(): void
    {
        $regular = MembershipClassification::activeDefault();
        $life = MembershipClassification::factory()->create(['name' => 'Life Member', 'is_active' => true]);
        $existingMember = Member::factory()->forClassification($regular)->create(['standing' => MemberStanding::Active]);
        $schedule = $this->createAnnualSchedule($regular);
        $operator = $this->createAssessmentsOperator();

        $preview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk();

        $fingerprint = (string) $preview->json('previewFingerprint');

        $newlyAddedMember = Member::factory()->forClassification($regular)->create(['standing' => MemberStanding::Active]);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
                'preview_fingerprint' => $fingerprint,
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('preview_fingerprint');

        $this->assertSame(0, Obligation::query()->count());

        $newlyAddedMember->update([
            'membership_classification_id' => $life->id,
            'membership_classification' => $life->name,
        ]);

        $batchPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $existingMember->id],
            ])
            ->assertOk();

        $existingMember->update([
            'membership_classification_id' => $life->id,
            'membership_classification' => $life->name,
        ]);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $existingMember->id],
                'preview_fingerprint' => (string) $batchPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('preview_fingerprint');

        $this->assertSame(0, Obligation::query()->count());
    }

    public function test_drift_refuses_stale_execution_when_member_standing_changes(): void
    {
        $regular = MembershipClassification::activeDefault();
        $member = Member::factory()->forClassification($regular)->create(['standing' => MemberStanding::Active]);
        $schedule = $this->createAnnualSchedule($regular);
        $operator = $this->createAssessmentsOperator();

        $cohortPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk();

        $batchPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $member->id],
            ])
            ->assertOk();

        $member->update(['standing' => MemberStanding::Inactive]);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
                'preview_fingerprint' => (string) $cohortPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('preview_fingerprint');

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $member->id],
                'preview_fingerprint' => (string) $batchPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('preview_fingerprint');

        $this->assertSame(0, Obligation::query()->count());
    }

    public function test_drift_refuses_stale_execution_when_duplicate_obligation_created_and_preserves_existing_obligation_fields(): void
    {
        $regular = MembershipClassification::activeDefault();
        $memberA = Member::factory()->forClassification($regular)->create(['standing' => MemberStanding::Active]);
        $memberB = Member::factory()->forClassification($regular)->create(['standing' => MemberStanding::Active]);
        $schedule = $this->createAnnualSchedule($regular);
        $operator = $this->createAssessmentsOperator();

        $preview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk();

        $preExistingUpdatedAt = CarbonImmutable::parse('2026-05-01 10:00:00', 'UTC');
        $preExistingObligation = Obligation::factory()->create([
            'member_id' => $memberA->id,
            'fee_schedule_id' => $schedule->id,
            'fiscal_year_id' => $schedule->fiscal_year_id,
            'status' => ObligationStatus::Active,
            'original_amount_owed' => '2450.50',
            'amount_owed' => '2450.50',
            'created_at' => $preExistingUpdatedAt,
            'updated_at' => $preExistingUpdatedAt,
        ]);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
                'preview_fingerprint' => (string) $preview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('preview_fingerprint');

        $preExistingObligation->refresh();
        $this->assertSame('2450.50', $preExistingObligation->amount_owed->toDecimalString());
        $this->assertSame('2450.50', $preExistingObligation->original_amount_owed->toDecimalString());
        $this->assertTrue($preExistingUpdatedAt->equalTo($preExistingObligation->updated_at));
        $this->assertSame(0, Obligation::query()->where('member_id', $memberB->id)->count());
        $this->assertSame(1, Obligation::query()->count());
    }

    public function test_drift_refuses_stale_execution_when_fee_schedule_components_updated_or_deactivated(): void
    {
        $regular = MembershipClassification::activeDefault();
        $member = Member::factory()->forClassification($regular)->create(['standing' => MemberStanding::Active]);
        $schedule = $this->createAnnualSchedule($regular, '1500.00', '900.00', '500.00', 2025);
        $operator = $this->createAssessmentsOperator();
        $operator->grantPermission(Permission::ManageFinanceSchedules);

        $previewBeforeUpdate = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $member->id],
            ])
            ->assertOk();

        $this->actingAs($operator)
            ->patch("/staff/finance/fee-schedules/{$schedule->id}", [
                'name' => $schedule->name,
                'description' => 'Updated component amount.',
                'kind' => FeeScheduleKind::AnnualDues->value,
                'fiscal_year_id' => (string) $schedule->fiscal_year_id,
                'membership_classification_id' => (string) $regular->id,
                'components' => [
                    ['component_type' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '1800.00', 'is_exempt' => false],
                    ['component_type' => FeeScheduleComponentType::AcmsDues->value, 'label' => 'ACMS Dues', 'amount' => '900.00', 'is_exempt' => false],
                    ['component_type' => FeeScheduleComponentType::MutualAidDues->value, 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules');

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $member->id],
                'preview_fingerprint' => (string) $previewBeforeUpdate->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('preview_fingerprint');

        $previewBeforeDeactivate = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk();

        $this->actingAs($operator)
            ->post("/staff/finance/fee-schedules/{$schedule->id}/deactivate")
            ->assertRedirect('/staff/finance/fee-schedules');

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
                'preview_fingerprint' => (string) $previewBeforeDeactivate->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('preview_fingerprint');

        $this->assertSame(0, Obligation::query()->count());
    }

    public function test_drift_refuses_stale_execution_when_only_fee_schedule_kind_or_metadata_changes_between_preview_and_confirmation(): void
    {
        $regular = MembershipClassification::activeDefault();
        $member = Member::factory()->forClassification($regular)->create(['standing' => MemberStanding::Active]);
        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $schedule = FeeSchedule::factory()->create([
            'name' => 'Configurable Intake Schedule FY 2025-2026',
            'description' => 'Initial new-member schedule.',
            'kind' => FeeScheduleKind::NewMember,
            'fiscal_year_id' => $fy->id,
            'membership_classification_id' => $regular->id,
            'nominal_total' => '3250.00',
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
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::AdditionalFee,
            'label' => 'Induction Fee',
            'amount' => '350.00',
            'is_exempt' => false,
            'sort_order' => 3,
        ]);

        $operator = $this->createAssessmentsOperator();
        $operator->grantPermission(Permission::ManageFinanceSchedules);

        $previewBeforeKindEdit = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $member->id],
            ])
            ->assertOk();

        $this->actingAs($operator)
            ->patch("/staff/finance/fee-schedules/{$schedule->id}", [
                'name' => $schedule->name,
                'description' => $schedule->description,
                'kind' => FeeScheduleKind::SpecialAssessment->value,
                'fiscal_year_id' => (string) $fy->id,
                'membership_classification_id' => (string) $regular->id,
                'components' => [
                    ['component_type' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => FeeScheduleComponentType::AcmsDues->value, 'label' => 'ACMS Dues', 'amount' => '900.00', 'is_exempt' => false],
                    ['component_type' => FeeScheduleComponentType::MutualAidDues->value, 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                    ['component_type' => FeeScheduleComponentType::AdditionalFee->value, 'label' => 'Induction Fee', 'amount' => '350.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasNoErrors();

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $member->id],
                'preview_fingerprint' => (string) $previewBeforeKindEdit->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('preview_fingerprint');

        $this->assertSame(0, Obligation::query()->count());
    }

    public function test_cohort_annual_dues_separates_designated_members_and_refuses_designation_drift_across_evidenced_cycle_rates(): void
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

        $regularPlain = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);
        $regularOfficer = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Ben',
            'last_name' => 'Santos',
            'standing' => MemberStanding::Active,
            'designations' => ['Officer'],
        ]);
        $regularPastPresident = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Cara',
            'last_name' => 'Diaz',
            'standing' => MemberStanding::Active,
            'designations' => ['Past President'],
        ]);
        $lifePlain = Member::factory()->forClassification($life)->create([
            'first_name' => 'Dante',
            'last_name' => 'Cruz',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);
        $lifePastPresident = Member::factory()->forClassification($life)->create([
            'first_name' => 'Elena',
            'last_name' => 'Ramos',
            'standing' => MemberStanding::Active,
            'designations' => ['Past President'],
        ]);
        $emeritusPlain = Member::factory()->forClassification($emeritus)->create([
            'first_name' => 'Felix',
            'last_name' => 'Torres',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);

        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $regularSchedule = $this->createAnnualScheduleForFiscalYear($fy, 'Regular Annual Dues FY 2025-2026', $regular, '1500.00', false, '900.00', false, '500.00', false);
        $lifeSchedule = $this->createAnnualScheduleForFiscalYear($fy, 'Life Annual Dues FY 2025-2026', $life, '0.00', true, '900.00', false, '500.00', false);
        $officerOrPastPresidentSchedule = $this->createAnnualScheduleForFiscalYear($fy, 'Past President / Qualifying Officer FY 2025-2026', $regular, '1500.00', false, '0.00', true, '200.00', false);
        $emeritusSchedule = $this->createAnnualScheduleForFiscalYear($fy, 'Emeritus Annual Dues FY 2025-2026', $emeritus, '0.00', true, '0.00', true, '200.00', false);
        $lifePastPresidentSchedule = $this->createAnnualScheduleForFiscalYear($fy, 'Life + Past President FY 2025-2026', $life, '0.00', true, '0.00', true, '200.00', false);

        $operator = $this->createAssessmentsOperator();

        $regularCohortPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $regularSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk();

        $regularCohortPreview
            ->assertJsonPath('activeMemberCount', 3)
            ->assertJsonPath('excludedByDesignationCount', 2)
            ->assertJsonPath('eligibleMemberCount', 1)
            ->assertJsonPath('perMemberAmount', '2900.00')
            ->assertJsonPath('totalNewAmount', '2900.00')
            ->assertJsonPath('canExecute', true);
        $this->assertEqualsCanonicalizing(
            [
                sprintf('%s (Officer)', $regularOfficer->fullName()),
                sprintf('%s (Past President)', $regularPastPresident->fullName()),
            ],
            $regularCohortPreview->json('excludedByDesignationNames'),
        );

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $regularSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
                'preview_fingerprint' => (string) $regularCohortPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHas('status', 'Assigned 1 dues assessment.');

        $this->assertSame(
            '2900.00',
            Obligation::query()->where('member_id', $regularPlain->id)->sole()->amount_owed->toDecimalString(),
        );
        $this->assertSame(0, Obligation::query()->where('member_id', $regularOfficer->id)->count());
        $this->assertSame(0, Obligation::query()->where('member_id', $regularPastPresident->id)->count());

        $lifeCohortPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $lifeSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $life->id,
            ])
            ->assertOk();

        $lifeCohortPreview
            ->assertJsonPath('activeMemberCount', 2)
            ->assertJsonPath('excludedByDesignationCount', 1)
            ->assertJsonPath('eligibleMemberCount', 1)
            ->assertJsonPath('totalNewAmount', '1400.00')
            ->assertJsonPath('canExecute', true);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $lifeSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $life->id,
                'preview_fingerprint' => (string) $lifeCohortPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();

        $this->assertSame(
            '1400.00',
            Obligation::query()->where('member_id', $lifePlain->id)->sole()->amount_owed->toDecimalString(),
        );
        $this->assertSame(0, Obligation::query()->where('member_id', $lifePastPresident->id)->count());

        $emeritusCohortPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $emeritusSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $emeritus->id,
            ])
            ->assertOk();

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $emeritusSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $emeritus->id,
                'preview_fingerprint' => (string) $emeritusCohortPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();

        $this->assertSame(
            '200.00',
            Obligation::query()->where('member_id', $emeritusPlain->id)->sole()->amount_owed->toDecimalString(),
        );

        $explicitDesignatedBatchPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $officerOrPastPresidentSchedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $regularOfficer->id, (string) $regularPastPresident->id],
            ])
            ->assertOk();

        $explicitDesignatedBatchPreview
            ->assertJsonPath('eligibleMemberCount', 2)
            ->assertJsonPath('designatedEligibleCount', 2)
            ->assertJsonPath('totalNewAmount', '3400.00')
            ->assertJsonPath('canExecute', true);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $officerOrPastPresidentSchedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $regularOfficer->id, (string) $regularPastPresident->id],
                'preview_fingerprint' => (string) $explicitDesignatedBatchPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();

        $this->assertSame(
            '1700.00',
            Obligation::query()->where('member_id', $regularOfficer->id)->sole()->amount_owed->toDecimalString(),
        );
        $this->assertSame(
            '1700.00',
            Obligation::query()->where('member_id', $regularPastPresident->id)->sole()->amount_owed->toDecimalString(),
        );

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $lifePastPresidentSchedule->id,
                'target_mode' => 'individual',
                'member_id' => (string) $lifePastPresident->id,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();

        $this->assertSame(
            '200.00',
            Obligation::query()->where('member_id', $lifePastPresident->id)->sole()->amount_owed->toDecimalString(),
        );

        $fyNext = FiscalYear::factory()->forStartYear(2026)->create(['label' => 'FY 2026-2027']);
        $regularNextSchedule = $this->createAnnualScheduleForFiscalYear($fyNext, 'Regular Annual Dues FY 2026-2027', $regular, '1500.00', false, '900.00', false, '500.00', false);

        $driftPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $regularNextSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk();

        $regularPlain->update(['designations' => ['Officer']]);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $regularNextSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
                'preview_fingerprint' => (string) $driftPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('preview_fingerprint');

        $this->assertSame(0, Obligation::query()->where('fee_schedule_id', $regularNextSchedule->id)->count());

        $allDesignatedPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $regularNextSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk();

        $allDesignatedPreview
            ->assertJsonPath('activeMemberCount', 3)
            ->assertJsonPath('excludedByDesignationCount', 3)
            ->assertJsonPath('eligibleMemberCount', 0)
            ->assertJsonPath('canExecute', false);
        $this->assertNotEmpty($allDesignatedPreview->json('blockingReasons'));
    }

    public function test_mixed_special_assessment_enforces_fiscal_year_designation_separation_and_drift_while_standalone_special_remains_unblocked(): void
    {
        $regular = MembershipClassification::activeDefault();
        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $plainMember = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'standing' => MemberStanding::Active,
            'designations' => [],
        ]);
        $designatedMember = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Ben',
            'last_name' => 'Santos',
            'standing' => MemberStanding::Active,
            'designations' => ['Past President'],
        ]);

        $operator = $this->createAssessmentsOperator();
        $operator->grantPermission(Permission::ManageFinanceSchedules);

        $yearlessMixed = FeeSchedule::factory()->create([
            'name' => 'Legacy Yearless Mixed Special',
            'kind' => FeeScheduleKind::SpecialAssessment,
            'fiscal_year_id' => null,
            'membership_classification_id' => $regular->id,
            'nominal_total' => '1800.00',
            'is_active' => true,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $yearlessMixed->id,
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => '1500.00',
            'is_exempt' => false,
            'sort_order' => 0,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $yearlessMixed->id,
            'component_type' => FeeScheduleComponentType::AdditionalFee,
            'label' => 'Convention Levy',
            'amount' => '300.00',
            'is_exempt' => false,
            'sort_order' => 1,
        ]);

        $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $yearlessMixed->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fee_schedule_id');

        $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $yearlessMixed->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $plainMember->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fee_schedule_id');

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $yearlessMixed->id,
                'target_mode' => 'individual',
                'member_id' => (string) $plainMember->id,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('fee_schedule_id');

        $this->assertSame(0, Obligation::query()->count());

        $mixedWithFy = FeeSchedule::factory()->create([
            'name' => 'Mixed Special FY 2025-2026',
            'kind' => FeeScheduleKind::SpecialAssessment,
            'fiscal_year_id' => $fy->id,
            'membership_classification_id' => $regular->id,
            'nominal_total' => '1800.00',
            'is_active' => true,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $mixedWithFy->id,
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => '1500.00',
            'is_exempt' => false,
            'sort_order' => 0,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $mixedWithFy->id,
            'component_type' => FeeScheduleComponentType::AdditionalFee,
            'label' => 'Convention Levy',
            'amount' => '300.00',
            'is_exempt' => false,
            'sort_order' => 1,
        ]);

        $mixedCohortPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $mixedWithFy->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk();

        $mixedCohortPreview
            ->assertJsonPath('activeMemberCount', 2)
            ->assertJsonPath('excludedByDesignationCount', 1)
            ->assertJsonPath('excludedByDesignationNames.0', sprintf('%s (Past President)', $designatedMember->fullName()))
            ->assertJsonPath('eligibleMemberCount', 1)
            ->assertJsonPath('totalNewAmount', '1800.00')
            ->assertJsonPath('canExecute', true);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $mixedWithFy->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
                'preview_fingerprint' => (string) $mixedCohortPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Obligation::query()->where('fee_schedule_id', $mixedWithFy->id)->count());
        $this->assertSame($plainMember->id, Obligation::query()->where('fee_schedule_id', $mixedWithFy->id)->sole()->member_id);

        $mixedBatchPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $mixedWithFy->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $designatedMember->id],
            ])
            ->assertOk();

        $mixedBatchPreview
            ->assertJsonPath('eligibleMemberCount', 1)
            ->assertJsonPath('designatedEligibleCount', 1)
            ->assertJsonPath('designatedEligibleNames.0', sprintf('%s (Past President)', $designatedMember->fullName()))
            ->assertJsonPath('canExecute', true);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $mixedWithFy->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $designatedMember->id],
                'preview_fingerprint' => (string) $mixedBatchPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Obligation::query()->where('fee_schedule_id', $mixedWithFy->id)->count());

        $newMemberSchedule = FeeSchedule::factory()->create([
            'name' => 'New Member FY 2025-2026',
            'kind' => FeeScheduleKind::NewMember,
            'fiscal_year_id' => $fy->id,
            'membership_classification_id' => $regular->id,
            'nominal_total' => '3250.00',
            'is_active' => true,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $newMemberSchedule->id,
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => '1500.00',
            'is_exempt' => false,
            'sort_order' => 0,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $newMemberSchedule->id,
            'component_type' => FeeScheduleComponentType::AcmsDues,
            'label' => 'ACMS Dues',
            'amount' => '900.00',
            'is_exempt' => false,
            'sort_order' => 1,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $newMemberSchedule->id,
            'component_type' => FeeScheduleComponentType::MutualAidDues,
            'label' => 'Mutual Aid Dues',
            'amount' => '500.00',
            'is_exempt' => false,
            'sort_order' => 2,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $newMemberSchedule->id,
            'component_type' => FeeScheduleComponentType::AdditionalFee,
            'label' => 'Induction Fee',
            'amount' => '350.00',
            'is_exempt' => false,
            'sort_order' => 3,
        ]);

        $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $newMemberSchedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk()
            ->assertJsonPath('excludedByDesignationCount', 1)
            ->assertJsonPath('eligibleMemberCount', 1)
            ->assertJsonPath('canExecute', true);

        $standaloneSpecial = FeeSchedule::factory()->create([
            'name' => 'Standalone Building Levy',
            'kind' => FeeScheduleKind::SpecialAssessment,
            'fiscal_year_id' => null,
            'membership_classification_id' => $regular->id,
            'nominal_total' => '500.00',
            'is_active' => true,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $standaloneSpecial->id,
            'component_type' => FeeScheduleComponentType::AdditionalFee,
            'label' => 'Building Levy',
            'amount' => '500.00',
            'is_exempt' => false,
            'sort_order' => 0,
        ]);

        $standaloneCohortPreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $standaloneSpecial->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk();

        $standaloneCohortPreview
            ->assertJsonPath('activeMemberCount', 2)
            ->assertJsonPath('excludedByDesignationCount', 0)
            ->assertJsonPath('eligibleMemberCount', 2)
            ->assertJsonPath('totalNewAmount', '1000.00')
            ->assertJsonPath('canExecute', true);

        $standaloneFingerprintBeforeDrift = (string) $standaloneCohortPreview->json('previewFingerprint');

        $this->actingAs($operator)
            ->patch("/staff/finance/fee-schedules/{$standaloneSpecial->id}", [
                'name' => $standaloneSpecial->name,
                'kind' => FeeScheduleKind::SpecialAssessment->value,
                'fiscal_year_id' => (string) $fy->id,
                'membership_classification_id' => (string) $regular->id,
                'components' => [
                    ['component_type' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '0.00', 'is_exempt' => true],
                    ['component_type' => FeeScheduleComponentType::AdditionalFee->value, 'label' => 'Building Levy', 'amount' => '500.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasNoErrors();

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $standaloneSpecial->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
                'preview_fingerprint' => $standaloneFingerprintBeforeDrift,
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('preview_fingerprint');

        $this->assertSame(0, Obligation::query()->where('fee_schedule_id', $standaloneSpecial->id)->count());

        $this->actingAs($operator)
            ->patch("/staff/finance/fee-schedules/{$standaloneSpecial->id}", [
                'name' => $standaloneSpecial->name,
                'kind' => FeeScheduleKind::SpecialAssessment->value,
                'fiscal_year_id' => null,
                'membership_classification_id' => (string) $regular->id,
                'components' => [
                    ['component_type' => FeeScheduleComponentType::AdditionalFee->value, 'label' => 'Building Levy', 'amount' => '500.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasNoErrors();

        $freshStandalonePreview = $this->actingAs($operator)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $standaloneSpecial->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk();

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $standaloneSpecial->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
                'preview_fingerprint' => (string) $freshStandalonePreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Obligation::query()->where('fee_schedule_id', $standaloneSpecial->id)->count());
    }

    private function createAnnualScheduleForFiscalYear(
        FiscalYear $fiscalYear,
        string $name,
        MembershipClassification $classification,
        string $pmaAmount,
        bool $pmaExempt,
        string $acmsAmount,
        bool $acmsExempt,
        string $mutualAidAmount,
        bool $mutualAidExempt,
    ): FeeSchedule {
        $nominalTotal = number_format(
            (float) $pmaAmount + (float) $acmsAmount + (float) $mutualAidAmount,
            2,
            '.',
            '',
        );

        $schedule = FeeSchedule::factory()->create([
            'name' => $name,
            'kind' => FeeScheduleKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'membership_classification_id' => $classification->id,
            'nominal_total' => $nominalTotal,
            'exemption_metadata' => null,
            'is_active' => true,
            'deactivated_at' => null,
        ]);

        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => $pmaAmount,
            'is_exempt' => $pmaExempt,
            'sort_order' => 0,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::AcmsDues,
            'label' => 'ACMS Dues',
            'amount' => $acmsAmount,
            'is_exempt' => $acmsExempt,
            'sort_order' => 1,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::MutualAidDues,
            'label' => 'Mutual Aid Dues',
            'amount' => $mutualAidAmount,
            'is_exempt' => $mutualAidExempt,
            'sort_order' => 2,
        ]);

        return $schedule;
    }

    private function createAssessmentsOperator(): User
    {
        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        return $operator;
    }

    private function createAnnualSchedule(
        ?MembershipClassification $classification = null,
        string $pmaAmount = '1500.00',
        string $acmsAmount = '900.00',
        string $mutualAidAmount = '500.00',
        int $startYear = 2025,
    ): FeeSchedule {
        $fy = FiscalYear::factory()->forStartYear($startYear)->create([
            'label' => sprintf('FY %d-%d', $startYear, $startYear + 1),
        ]);

        $nominalTotal = number_format(
            (float) $pmaAmount + (float) $acmsAmount + (float) $mutualAidAmount,
            2,
            '.',
            '',
        );

        $schedule = FeeSchedule::factory()->create([
            'name' => sprintf('Annual Dues %s', $fy->label),
            'kind' => FeeScheduleKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'membership_classification_id' => $classification?->id,
            'nominal_total' => $nominalTotal,
            'exemption_metadata' => null,
            'is_active' => true,
            'deactivated_at' => null,
        ]);

        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => $pmaAmount,
            'is_exempt' => false,
            'sort_order' => 0,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::AcmsDues,
            'label' => 'ACMS Dues',
            'amount' => $acmsAmount,
            'is_exempt' => false,
            'sort_order' => 1,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::MutualAidDues,
            'label' => 'Mutual Aid Dues',
            'amount' => $mutualAidAmount,
            'is_exempt' => false,
            'sort_order' => 2,
        ]);

        return $schedule;
    }
}
