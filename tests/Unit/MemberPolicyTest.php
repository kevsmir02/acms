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
}
