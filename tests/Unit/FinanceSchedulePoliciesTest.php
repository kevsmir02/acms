<?php

namespace Tests\Unit;

use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\FeeSchedule;
use App\Models\Member;
use App\Models\User;
use App\Policies\BalanceDefinitionPolicy;
use App\Policies\FeeSchedulePolicy;
use App\Policies\FiscalYearPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceSchedulePoliciesTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_schedule_policies_require_explicit_permission_independent_of_other_permissions_and_designations(): void
    {
        $fiscalYearPolicy = new FiscalYearPolicy;
        $feeSchedulePolicy = new FeeSchedulePolicy;
        $balanceDefinitionPolicy = new BalanceDefinitionPolicy;

        $feeSchedule = new FeeSchedule;
        $balanceDefinition = new BalanceDefinition;

        $designatedMember = Member::factory()->create([
            'membership_classification' => 'Life Member - Past President',
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberAccount = User::factory()->forMember($designatedMember)->create();

        $rosterAndClassificationsStaff = User::factory()->create(['member_id' => null]);
        $rosterAndClassificationsStaff->grantPermission(Permission::BrowseRoster);
        $rosterAndClassificationsStaff->grantPermission(Permission::ManageClassifications);

        $financeStaff = User::factory()->create(['member_id' => null]);
        $financeStaff->grantPermission(Permission::ManageFinanceSchedules);

        $this->assertSame('finance.schedules.manage', Permission::ManageFinanceSchedules->value);

        foreach ([$memberAccount, $rosterAndClassificationsStaff] as $unauthorized) {
            $this->assertFalse($fiscalYearPolicy->viewAny($unauthorized));
            $this->assertFalse($fiscalYearPolicy->create($unauthorized));

            $this->assertFalse($feeSchedulePolicy->viewAny($unauthorized));
            $this->assertFalse($feeSchedulePolicy->create($unauthorized));
            $this->assertFalse($feeSchedulePolicy->update($unauthorized, $feeSchedule));
            $this->assertFalse($feeSchedulePolicy->deactivate($unauthorized, $feeSchedule));

            $this->assertFalse($balanceDefinitionPolicy->viewAny($unauthorized));
            $this->assertFalse($balanceDefinitionPolicy->create($unauthorized));
            $this->assertFalse($balanceDefinitionPolicy->update($unauthorized, $balanceDefinition));
            $this->assertFalse($balanceDefinitionPolicy->deactivate($unauthorized, $balanceDefinition));
        }

        $this->assertTrue($fiscalYearPolicy->viewAny($financeStaff));
        $this->assertTrue($fiscalYearPolicy->create($financeStaff));

        $this->assertTrue($feeSchedulePolicy->viewAny($financeStaff));
        $this->assertTrue($feeSchedulePolicy->create($financeStaff));
        $this->assertTrue($feeSchedulePolicy->update($financeStaff, $feeSchedule));
        $this->assertTrue($feeSchedulePolicy->deactivate($financeStaff, $feeSchedule));

        $this->assertTrue($balanceDefinitionPolicy->viewAny($financeStaff));
        $this->assertTrue($balanceDefinitionPolicy->create($financeStaff));
        $this->assertTrue($balanceDefinitionPolicy->update($financeStaff, $balanceDefinition));
        $this->assertTrue($balanceDefinitionPolicy->deactivate($financeStaff, $balanceDefinition));
    }
}
