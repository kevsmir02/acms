<?php

namespace Tests\Unit;

use App\Enums\Permission;
use App\Models\Member;
use App\Models\User;
use App\Policies\MemberPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_ownership_policy_allows_only_the_linked_member(): void
    {
        $policy = new MemberPolicy;
        $memberA = Member::factory()->create();
        $memberB = Member::factory()->create();
        $accountA = User::factory()->forMember($memberA)->create();
        $unlinkedAccount = User::factory()->create(['member_id' => null]);

        $this->assertTrue($policy->viewOwnProfile($accountA, $memberA));
        $this->assertFalse($policy->viewOwnProfile($accountA, $memberB));
        $this->assertFalse($policy->viewOwnProfile($unlinkedAccount, $memberA));
        $this->assertTrue($policy->updateOwnProfile($accountA, $memberA));
        $this->assertFalse($policy->updateOwnProfile($accountA, $memberB));
        $this->assertFalse($policy->updateOwnProfile($unlinkedAccount, $memberA));
    }

    public function test_roster_policy_requires_explicit_permission_not_society_designations(): void
    {
        $policy = new MemberPolicy;
        $memberWithDesignations = Member::factory()->create([
            'membership_classification' => 'Life Member - Past President',
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberAccount = User::factory()->forMember($memberWithDesignations)->create();

        $staffOperator = User::factory()->create(['member_id' => null]);
        $staffOperator->grantPermission(Permission::BrowseRoster);

        $this->assertFalse($policy->viewAny($memberAccount));
        $this->assertFalse($policy->view($memberAccount, $memberWithDesignations));
        $this->assertTrue($policy->viewAny($staffOperator));
        $this->assertTrue($policy->view($staffOperator, $memberWithDesignations));
        $this->assertFalse($policy->updateOwnProfile($staffOperator, $memberWithDesignations));
    }

    public function test_member_management_and_account_provisioning_policies_are_independent_of_roster_classifications_and_designations(): void
    {
        $policy = new MemberPolicy;
        $member = Member::factory()->create([
            'membership_classification' => 'Life Member - Past President',
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberAccount = User::factory()->forMember($member)->create();

        $rosterOnly = User::factory()->create(['member_id' => null]);
        $rosterOnly->grantPermission(Permission::BrowseRoster);

        $classificationsOnly = User::factory()->create(['member_id' => null]);
        $classificationsOnly->grantPermission(Permission::ManageClassifications);

        $membersManager = User::factory()->create(['member_id' => null]);
        $membersManager->grantPermission(Permission::ManageMembers);

        $accountProvisioner = User::factory()->create(['member_id' => null]);
        $accountProvisioner->grantPermission(Permission::ProvisionAccounts);

        $this->assertFalse($policy->create($memberAccount));
        $this->assertFalse($policy->update($memberAccount, $member));
        $this->assertFalse($policy->provisionSignInAccount($memberAccount, $member));

        $this->assertFalse($policy->create($rosterOnly));
        $this->assertFalse($policy->update($rosterOnly, $member));
        $this->assertFalse($policy->provisionSignInAccount($rosterOnly, $member));

        $this->assertFalse($policy->create($classificationsOnly));
        $this->assertFalse($policy->update($classificationsOnly, $member));
        $this->assertFalse($policy->provisionSignInAccount($classificationsOnly, $member));

        $this->assertTrue($policy->create($membersManager));
        $this->assertTrue($policy->update($membersManager, $member));
        $this->assertFalse($policy->viewAny($membersManager));
        $this->assertFalse($policy->provisionSignInAccount($membersManager, $member));

        $this->assertTrue($policy->provisionSignInAccount($accountProvisioner, $member));
        $this->assertFalse($policy->create($accountProvisioner));
        $this->assertFalse($policy->update($accountProvisioner, $member));
        $this->assertFalse($policy->viewAny($accountProvisioner));

        $onBehalfStaff = User::factory()->create(['member_id' => null]);
        $onBehalfStaff->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $this->assertFalse($policy->submitPaymentOnBehalf($memberAccount, $member));
        $this->assertFalse($policy->submitPaymentOnBehalf($rosterOnly, $member));
        $this->assertFalse($policy->submitPaymentOnBehalf($membersManager, $member));
        $this->assertTrue($policy->submitPaymentOnBehalf($onBehalfStaff, $member));
        $this->assertFalse($policy->viewAny($onBehalfStaff));
        $this->assertFalse($policy->update($onBehalfStaff, $member));

        $accountHelper = User::factory()->create(['member_id' => null]);
        $accountHelper->grantPermission(Permission::AssistAccountAccess);

        $this->assertFalse($policy->assistAccountAccess($memberAccount, $member));
        $this->assertFalse($policy->assistAccountAccess($rosterOnly, $member));
        $this->assertFalse($policy->assistAccountAccess($classificationsOnly, $member));
        $this->assertFalse($policy->assistAccountAccess($membersManager, $member));
        $this->assertFalse($policy->assistAccountAccess($accountProvisioner, $member));
        $this->assertFalse($policy->assistAccountAccess($onBehalfStaff, $member));
        $this->assertTrue($policy->assistAccountAccess($accountHelper, $member));
        $this->assertFalse($policy->provisionSignInAccount($accountHelper, $member));
        $this->assertFalse($policy->create($accountHelper));
        $this->assertFalse($policy->update($accountHelper, $member));
        $this->assertFalse($policy->viewAny($accountHelper));
    }
}
