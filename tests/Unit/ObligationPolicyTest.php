<?php

namespace Tests\Unit;

use App\Enums\Permission;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\User;
use App\Policies\ObligationPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ObligationPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_obligation_policy_requires_explicit_assessment_permission_independent_of_other_permissions_and_designations(): void
    {
        $policy = new ObligationPolicy;
        $obligation = new Obligation;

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

        $assessmentsOperator = User::factory()->create(['member_id' => null]);
        $assessmentsOperator->grantPermission(Permission::ManageFinanceAssessments);

        foreach ([$memberUser, $outsider, $otherStaff] as $denied) {
            $this->assertFalse($policy->viewAny($denied));
            $this->assertFalse($policy->assign($denied));
            $this->assertFalse($policy->encodeBalance($denied));
            $this->assertFalse($policy->dismissReview($denied, $obligation));
            $this->assertFalse($policy->revise($denied, $obligation));
            $this->assertFalse($policy->void($denied, $obligation));
        }

        $this->assertTrue($policy->viewAny($assessmentsOperator));
        $this->assertTrue($policy->assign($assessmentsOperator));
        $this->assertTrue($policy->encodeBalance($assessmentsOperator));
        $this->assertTrue($policy->dismissReview($assessmentsOperator, $obligation));
        $this->assertTrue($policy->revise($assessmentsOperator, $obligation));
        $this->assertTrue($policy->void($assessmentsOperator, $obligation));
    }
}
