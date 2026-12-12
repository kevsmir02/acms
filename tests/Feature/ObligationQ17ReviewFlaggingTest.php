<?php

namespace Tests\Feature;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\MemberStanding;
use App\Enums\ObligationEventType;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleComponent;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\ObligationEvent;
use App\Models\User;
use App\Support\Finance\ObligationSettlementStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ObligationQ17ReviewFlaggingTest extends TestCase
{
    use RefreshDatabase;

    public function test_changing_member_classification_or_designations_flags_active_unpaid_dues_assessments_without_altering_amounts_or_snapshots(): void
    {
        $regular = MembershipClassification::activeDefault();
        $life = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $member = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'designations' => [],
        ]);

        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $annualSchedule = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues FY 2025-2026',
            'kind' => FeeScheduleKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'membership_classification_id' => $regular->id,
            'nominal_total' => '2900.00',
            'exemption_metadata' => [
                'ruleLabel' => 'Standard Regular Dues',
                'notes' => null,
                'exemptComponents' => [],
            ],
            'is_active' => true,
            'deactivated_at' => null,
        ]);

        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $annualSchedule->id,
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => '1500.00',
            'is_exempt' => false,
            'sort_order' => 0,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $annualSchedule->id,
            'component_type' => FeeScheduleComponentType::AcmsDues,
            'label' => 'ACMS Dues',
            'amount' => '900.00',
            'is_exempt' => false,
            'sort_order' => 1,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $annualSchedule->id,
            'component_type' => FeeScheduleComponentType::MutualAidDues,
            'label' => 'Mutual Aid Dues',
            'amount' => '500.00',
            'is_exempt' => false,
            'sort_order' => 2,
        ]);

        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::ManageFinanceAssessments);
        $staff->grantPermission(Permission::ManageMembers);

        $this->actingAs($staff)
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $annualSchedule->id,
                'target_mode' => 'individual',
                'member_id' => (string) $member->id,
            ])
            ->assertSessionHasNoErrors();

        $activeDues = Obligation::query()
            ->where('member_id', $member->id)
            ->where('obligation_kind', ObligationKind::AnnualDues->value)
            ->firstOrFail();

        $originalBreakdown = $activeDues->original_component_breakdown;
        $originalExemption = $activeDues->original_exemption_basis;
        $originalScheduleSnapshot = $activeDues->original_schedule_snapshot;

        $balanceDefinition = BalanceDefinition::factory()->create(['is_active' => true]);
        $historicalBalance = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'amount_owed' => '1200.00',
            'original_amount_owed' => '1200.00',
        ]);

        $voidedDues = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'status' => ObligationStatus::Voided,
            'voided_at' => now()->utc(),
        ]);

        $this->actingAs($staff)
            ->patch("/staff/members/{$member->id}", [
                'first_name' => $member->first_name,
                'last_name' => $member->last_name,
                'membership_classification_id' => $life->id,
                'designations' => ['Past President'],
                'standing' => MemberStanding::Active->value,
                'external_approval_reference' => 'BOARD-Q17-2026',
                'change_reason' => 'Approved synthetic classification and Past President update.',
            ])
            ->assertRedirect("/staff/members/{$member->id}/edit")
            ->assertSessionHasNoErrors();

        $activeDues->refresh();
        $historicalBalance->refresh();
        $voidedDues->refresh();

        $this->assertTrue($activeDues->needs_review);
        $this->assertNotNull($activeDues->review_flagged_at);
        $this->assertNotNull($activeDues->review_flag_reason);
        $this->assertStringContainsString('classification', strtolower((string) $activeDues->review_flag_reason));
        $this->assertSame('2900.00', $activeDues->amount_owed->toDecimalString());
        $this->assertSame('2900.00', $activeDues->original_amount_owed->toDecimalString());
        $this->assertSame($originalBreakdown, $activeDues->original_component_breakdown);
        $this->assertSame($originalExemption, $activeDues->original_exemption_basis);
        $this->assertSame($originalScheduleSnapshot, $activeDues->original_schedule_snapshot);

        $this->assertFalse($historicalBalance->needs_review);
        $this->assertNull($historicalBalance->review_flagged_at);
        $this->assertFalse($voidedDues->needs_review);

        $flagEvent = ObligationEvent::query()
            ->where('obligation_id', $activeDues->id)
            ->where('event_type', ObligationEventType::ReviewFlagged->value)
            ->firstOrFail();

        $this->assertSame($staff->id, $flagEvent->actor_user_id);
        $this->assertSame('2900.00', $flagEvent->before_amount_owed->toDecimalString());
        $this->assertSame('2900.00', $flagEvent->after_amount_owed->toDecimalString());
        $this->assertSame('BOARD-Q17-2026', $flagEvent->external_approval_reference);
    }

    public function test_q17_hook_skips_assessments_with_confirmed_settlement_and_ignores_non_classification_edits(): void
    {
        $regular = MembershipClassification::activeDefault();
        $life = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $member = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
            'phone' => '+63 917 555 0001',
            'designations' => [],
        ]);

        $unpaidDues = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'status' => ObligationStatus::Active,
        ]);

        $settledDues = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::NewMember,
            'status' => ObligationStatus::Active,
        ]);

        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::ManageMembers);

        $settledId = $settledDues->id;
        $this->app->instance(ObligationSettlementGuard::class, new class($settledId) implements ObligationSettlementGuard
        {
            public function __construct(private readonly int $settledId) {}

            public function inspect(Obligation $obligation): ObligationSettlementStatus
            {
                if ($obligation->id === $this->settledId) {
                    return new ObligationSettlementStatus(hasConfirmedPayments: true);
                }

                return ObligationSettlementStatus::clear();
            }
        });

        $this->actingAs($staff)
            ->patch("/staff/members/{$member->id}", [
                'first_name' => $member->first_name,
                'last_name' => $member->last_name,
                'phone' => '+63 917 555 0002',
                'membership_classification_id' => $regular->id,
                'designations' => [],
                'standing' => MemberStanding::Active->value,
            ])
            ->assertRedirect("/staff/members/{$member->id}/edit");

        $this->assertFalse($unpaidDues->fresh()?->needs_review);
        $this->assertFalse($settledDues->fresh()?->needs_review);

        $this->actingAs($staff)
            ->patch("/staff/members/{$member->id}", [
                'first_name' => $member->first_name,
                'last_name' => $member->last_name,
                'phone' => '+63 917 555 0002',
                'membership_classification_id' => $life->id,
                'designations' => [],
                'standing' => MemberStanding::Active->value,
                'external_approval_reference' => 'BOARD-Q17-SKIP-01',
                'change_reason' => 'Approved synthetic classification transition to Life Member.',
            ])
            ->assertRedirect("/staff/members/{$member->id}/edit");

        $this->assertTrue($unpaidDues->fresh()?->needs_review);
        $this->assertFalse($settledDues->fresh()?->needs_review);
    }
}
