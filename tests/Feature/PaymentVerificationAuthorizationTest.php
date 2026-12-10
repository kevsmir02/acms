<?php

namespace Tests\Feature;

use App\Enums\PaymentDeclineReason;
use App\Enums\Permission;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentVerificationAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_verification_routes_deny_guests_members_outsiders_and_staff_without_verify_permission(): void
    {
        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberUser = User::factory()->forMember($member)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $otherStaff = User::factory()->create(['member_id' => null]);
        $otherStaff->grantPermission(Permission::BrowseRoster);
        $otherStaff->grantPermission(Permission::ManageFinanceAssessments);
        $otherStaff->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
        ]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '2900.00',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);
        $attempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '2900.00',
        ]);

        $confirmPayload = [
            'payment_review_attempt_id' => $attempt->id,
            'allocations' => [
                [
                    'obligation_id' => $obligation->id,
                    'allocated_amount' => '2900.00',
                ],
            ],
        ];
        $declinePayload = [
            'payment_review_attempt_id' => $attempt->id,
            'decline_reason' => PaymentDeclineReason::UnreadableOrWrongProof->value,
        ];

        $this->get('/staff/finance/verifications')->assertRedirect('/login');
        $this->get("/staff/finance/verifications/{$submission->id}")->assertRedirect('/login');
        $this->post("/staff/finance/verifications/{$submission->id}/confirm", $confirmPayload)->assertRedirect('/login');
        $this->post("/staff/finance/verifications/{$submission->id}/decline", $declinePayload)->assertRedirect('/login');

        foreach ([$memberUser, $outsider, $otherStaff] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->get('/staff/finance/verifications')
                ->assertForbidden()
                ->assertDontSee('Elena');

            $this->actingAs($unauthorized)
                ->get("/staff/finance/verifications/{$submission->id}")
                ->assertForbidden()
                ->assertDontSee('2900.00');

            $this->actingAs($unauthorized)
                ->get('/staff/finance/verifications/999999')
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->post("/staff/finance/verifications/{$submission->id}/confirm", $confirmPayload)
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->post("/staff/finance/verifications/{$submission->id}/decline", $declinePayload)
                ->assertForbidden();
        }
    }

    public function test_verifier_only_operator_lands_on_verification_queue_and_synthetic_seeder_provisions_verifier(): void
    {
        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $verifier = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_PAYMENT_VERIFIER_EMAIL)
            ->firstOrFail();

        $this->assertTrue($verifier->hasPermission(Permission::VerifyPayments));
        $this->assertFalse($verifier->hasPermission(Permission::ManageFinanceAssessments));
        $this->assertSame('staff.finance.verifications.index', $verifier->defaultHomeRouteName());

        $this->post('/login', [
            'email' => SyntheticFixtureSeeder::STAFF_PAYMENT_VERIFIER_EMAIL,
            'password' => SyntheticFixtureSeeder::DEFAULT_PASSWORD,
        ])->assertRedirect('/staff/finance/verifications');

        $this->actingAs($verifier)
            ->get('/')
            ->assertRedirect('/staff/finance/verifications');
    }
}
