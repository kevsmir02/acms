<?php

namespace Tests\Unit;

use App\Enums\Permission;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\User;
use App\Policies\MembershipClassificationPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MembershipClassificationPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_classification_management_policy_requires_explicit_permission_separate_from_roster_and_designations(): void
    {
        $policy = new MembershipClassificationPolicy;
        $classification = MembershipClassification::activeDefault();

        $designatedMember = Member::factory()->create([
            'membership_classification' => 'Life Member - Past President',
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberAccount = User::factory()->forMember($designatedMember)->create();

        $rosterOnlyStaff = User::factory()->create(['member_id' => null]);
        $rosterOnlyStaff->grantPermission(Permission::BrowseRoster);

        $classificationStaff = User::factory()->create(['member_id' => null]);
        $classificationStaff->grantPermission(Permission::ManageClassifications);

        $this->assertFalse($policy->viewAny($memberAccount));
        $this->assertFalse($policy->create($memberAccount));
        $this->assertFalse($policy->update($memberAccount, $classification));
        $this->assertFalse($policy->deactivate($memberAccount, $classification));

        $this->assertFalse($policy->viewAny($rosterOnlyStaff));
        $this->assertFalse($policy->create($rosterOnlyStaff));
        $this->assertFalse($policy->update($rosterOnlyStaff, $classification));
        $this->assertFalse($policy->deactivate($rosterOnlyStaff, $classification));

        $this->assertTrue($policy->viewAny($classificationStaff));
        $this->assertTrue($policy->create($classificationStaff));
        $this->assertTrue($policy->update($classificationStaff, $classification));
        $this->assertTrue($policy->deactivate($classificationStaff, $classification));
    }
}
