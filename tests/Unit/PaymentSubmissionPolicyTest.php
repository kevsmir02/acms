<?php

namespace Tests\Unit;

use App\Enums\Permission;
use App\Models\Member;
use App\Models\PaymentSubmission;
use App\Models\User;
use App\Policies\PaymentSubmissionPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentSubmissionPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_payment_verification_policy_requires_explicit_verify_permission_independent_of_designations_and_other_permissions(): void
    {
        $policy = new PaymentSubmissionPolicy;

        $member = Member::factory()->create([
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberUser = User::factory()->forMember($member)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $otherStaff = User::factory()->create(['member_id' => null]);
        $otherStaff->grantPermission(Permission::BrowseRoster);
        $otherStaff->grantPermission(Permission::ManageFinanceSchedules);
        $otherStaff->grantPermission(Permission::ManageFinanceAssessments);
        $otherStaff->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $submission = PaymentSubmission::factory()->create(['member_id' => $member->id]);

        foreach ([$memberUser, $outsider, $otherStaff] as $unauthorized) {
            $this->assertFalse($policy->viewVerificationQueue($unauthorized));
            $this->assertFalse($policy->viewForVerification($unauthorized, $submission));
            $this->assertFalse($policy->confirm($unauthorized, $submission));
            $this->assertFalse($policy->decline($unauthorized, $submission));
        }

        $this->assertTrue($policy->viewVerificationQueue($verifier));
        $this->assertTrue($policy->viewForVerification($verifier, $submission));
        $this->assertTrue($policy->confirm($verifier, $submission));
        $this->assertTrue($policy->decline($verifier, $submission));
    }

    public function test_staff_on_behalf_and_member_replacement_policies_enforce_explicit_permissions_and_ownership(): void
    {
        $policy = new PaymentSubmissionPolicy;

        $owner = Member::factory()->create([
            'designations' => ['Past President', 'Officer'],
        ]);
        $ownerUser = User::factory()->forMember($owner)->create();

        $peer = Member::factory()->create([
            'designations' => ['Past President', 'Officer'],
        ]);
        $peerUser = User::factory()->forMember($peer)->create();

        $outsider = User::factory()->create(['member_id' => null]);

        $verifierAndAdmin = User::factory()->create(['member_id' => null]);
        $verifierAndAdmin->grantPermission(Permission::BrowseRoster);
        $verifierAndAdmin->grantPermission(Permission::ManageMembers);
        $verifierAndAdmin->grantPermission(Permission::ManageFinanceAssessments);
        $verifierAndAdmin->grantPermission(Permission::VerifyPayments);

        $onBehalfStaff = User::factory()->create(['member_id' => null]);
        $onBehalfStaff->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $submission = PaymentSubmission::factory()->create(['member_id' => $owner->id]);

        $this->assertTrue($policy->replaceOwn($ownerUser, $submission));
        $this->assertFalse($policy->replaceOwn($peerUser, $submission));
        $this->assertFalse($policy->replaceOwn($outsider, $submission));
        $this->assertFalse($policy->replaceOwn($verifierAndAdmin, $submission));
        $this->assertFalse($policy->replaceOwn($onBehalfStaff, $submission));

        foreach ([$ownerUser, $peerUser, $outsider, $verifierAndAdmin] as $unauthorized) {
            $this->assertFalse($policy->submitOnBehalf($unauthorized));
            $this->assertFalse($policy->replaceOnBehalf($unauthorized, $submission));
        }

        $this->assertTrue($policy->submitOnBehalf($onBehalfStaff));
        $this->assertTrue($policy->replaceOnBehalf($onBehalfStaff, $submission));
        $this->assertFalse($policy->viewVerificationQueue($onBehalfStaff));
        $this->assertFalse($policy->confirm($onBehalfStaff, $submission));
        $this->assertFalse($policy->decline($onBehalfStaff, $submission));
    }
}
