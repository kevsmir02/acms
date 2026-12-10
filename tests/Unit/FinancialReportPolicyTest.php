<?php

namespace Tests\Unit;

use App\Enums\Permission;
use App\Models\Member;
use App\Models\User;
use App\Policies\FinancialReportPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialReportPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_financial_report_policy_requires_explicit_view_permission_independent_of_other_permissions_and_designations(): void
    {
        $policy = new FinancialReportPolicy;

        $designatedMember = Member::factory()->create([
            'membership_classification' => 'Life Member - Past President',
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberUser = User::factory()->forMember($designatedMember)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $otherStaff = User::factory()->create(['member_id' => null]);
        $otherStaff->grantPermission(Permission::BrowseRoster);
        $otherStaff->grantPermission(Permission::ManageClassifications);
        $otherStaff->grantPermission(Permission::ManageMembers);
        $otherStaff->grantPermission(Permission::ProvisionAccounts);
        $otherStaff->grantPermission(Permission::ManageFinanceSchedules);
        $otherStaff->grantPermission(Permission::ManageFinanceAssessments);
        $otherStaff->grantPermission(Permission::VerifyPayments);
        $otherStaff->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $reportsOperator = User::factory()->create(['member_id' => null]);
        $reportsOperator->grantPermission(Permission::ViewFinancialReports);

        foreach ([$memberUser, $outsider, $otherStaff] as $denied) {
            $this->assertFalse($policy->viewAny($denied));
        }

        $this->assertTrue($policy->viewAny($reportsOperator));
    }
}
