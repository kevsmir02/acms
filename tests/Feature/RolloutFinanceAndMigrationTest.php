<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\FeeSchedule;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RolloutFinanceAndMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_payment_entry_starts_unselected_by_default_and_gates_prc_number_on_browse_roster(): void
    {
        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-D15-001',
            'prc_number' => 'PRC-PRIVATE-991',
        ]);

        $submitterOnly = User::factory()->create(['member_id' => null]);
        $submitterOnly->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $this->actingAs($submitterOnly)
            ->get(route('staff.finance.payment-submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/finance/payment-submissions/index')
                ->where('selectedMemberId', null)
                ->where('selectedMember', null)
                ->where('memberOptions.0.id', (string) $member->id)
                ->where('memberOptions.0.prcNumber', null)
            );

        $this->actingAs($submitterOnly)
            ->get(route('staff.finance.payment-submissions.index', ['member' => $member->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/finance/payment-submissions/index')
                ->where('selectedMemberId', (string) $member->id)
                ->where('selectedMember.member.id', (string) $member->id)
            );

        $submitterWithRoster = User::factory()->create(['member_id' => null]);
        $submitterWithRoster->grantPermission(Permission::SubmitPaymentsOnBehalf);
        $submitterWithRoster->grantPermission(Permission::BrowseRoster);

        $this->actingAs($submitterWithRoster)
            ->get(route('staff.finance.payment-submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/finance/payment-submissions/index')
                ->where('selectedMemberId', null)
                ->where('memberOptions.0.prcNumber', 'PRC-PRIVATE-991')
            );
    }

    public function test_inactive_fee_schedules_and_balance_definitions_remain_editable(): void
    {
        $financeStaff = User::factory()->create(['member_id' => null]);
        $financeStaff->grantPermission(Permission::ManageFinanceSchedules);

        $inactiveSchedule = FeeSchedule::factory()->create([
            'name' => 'Archived Regular Dues',
            'is_active' => false,
            'deactivated_at' => now(),
        ]);

        $this->actingAs($financeStaff)
            ->patch(route('staff.finance.fee-schedules.update', $inactiveSchedule), [
                'name' => 'Archived Regular Dues Corrected',
                'description' => 'Updated historical description.',
                'kind' => 'annual_dues',
                'fiscal_year_id' => $inactiveSchedule->fiscal_year_id,
                'membership_classification_id' => $inactiveSchedule->membership_classification_id,
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '900.00', 'is_exempt' => false],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect(route('staff.finance.fee-schedules.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('fee_schedules', [
            'id' => $inactiveSchedule->id,
            'name' => 'Archived Regular Dues Corrected',
            'is_active' => false,
        ]);

        $inactiveDefinition = BalanceDefinition::factory()->create([
            'title' => 'Archived Paper Ledger',
            'is_active' => false,
            'deactivated_at' => now(),
        ]);

        $this->actingAs($financeStaff)
            ->patch(route('staff.finance.balance-definitions.update', $inactiveDefinition), [
                'title' => 'Archived Paper Ledger Corrected',
                'description' => 'Clarified scope.',
            ])
            ->assertRedirect(route('staff.finance.balance-definitions.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('balance_definitions', [
            'id' => $inactiveDefinition->id,
            'title' => 'Archived Paper Ledger Corrected',
            'is_active' => false,
        ]);
    }
}
