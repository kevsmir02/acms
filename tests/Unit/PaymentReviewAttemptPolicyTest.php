<?php

namespace Tests\Unit;

use App\Enums\Permission;
use App\Models\Member;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\User;
use App\Policies\PaymentReviewAttemptPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentReviewAttemptPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_owning_member_can_view_only_current_attempt_proof_and_authorized_staff_can_view_all(): void
    {
        $member = Member::factory()->create();
        $peerMember = Member::factory()->create();

        $ownerUser = User::factory()->forMember($member)->create();
        $peerUser = User::factory()->forMember($peerMember)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $rosterStaff = User::factory()->create(['member_id' => null]);
        $rosterStaff->grantPermission(Permission::BrowseRoster);
        $rosterStaff->grantPermission(Permission::ManageFinanceAssessments);

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $submitOnBehalfStaff = User::factory()->create(['member_id' => null]);
        $submitOnBehalfStaff->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $ownerUser->id,
        ]);

        $supersededAttempt = PaymentReviewAttempt::factory()->declined()->create([
            'payment_submission_id' => $submission->id,
            'attempt_number' => 1,
            'previous_attempt_id' => null,
            'is_current' => false,
            'submitted_by_user_id' => $ownerUser->id,
        ]);

        $currentAttempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'attempt_number' => 2,
            'previous_attempt_id' => $supersededAttempt->id,
            'is_current' => true,
            'submitted_by_user_id' => $ownerUser->id,
        ]);

        $policy = new PaymentReviewAttemptPolicy;

        $this->assertTrue($policy->viewProof($ownerUser, $currentAttempt));
        $this->assertFalse($policy->viewProof($ownerUser, $supersededAttempt));

        $this->assertFalse($policy->viewProof($peerUser, $currentAttempt));
        $this->assertFalse($policy->viewProof($peerUser, $supersededAttempt));

        $this->assertFalse($policy->viewProof($outsider, $currentAttempt));
        $this->assertFalse($policy->viewProof($rosterStaff, $currentAttempt));

        $this->assertTrue($policy->viewProof($verifier, $currentAttempt));
        $this->assertTrue($policy->viewProof($verifier, $supersededAttempt));

        $this->assertTrue($policy->viewProof($submitOnBehalfStaff, $currentAttempt));
        $this->assertTrue($policy->viewProof($submitOnBehalfStaff, $supersededAttempt));
    }
}
