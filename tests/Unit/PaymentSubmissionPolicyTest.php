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
}
