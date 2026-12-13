<?php

namespace Tests\Feature;

use App\Actions\Accounts\RequestAccountRecovery;
use App\Enums\AccountContactChannelOwnership;
use App\Enums\AccountRecoveryRequestReason;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationPurpose;
use App\Enums\MemberStanding;
use App\Enums\Permission;
use App\Models\AccountHandoffToken;
use App\Models\AccountVerificationDecision;
use App\Models\Member;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccountRecoveryRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_view_account_recovery_request_page_with_private_headers(): void
    {
        $response = $this->get('/account-recovery');

        $response
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/account-recovery')
                ->where('status', null)
            );

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_recovery_request_returns_identical_neutral_response_for_all_account_states_and_routes_unsuitable_contacts_to_assisted_handling_with_zero_writes(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::ProvisionAccounts);

        $eligibleMember = Member::factory()->create([
            'pma_number' => 'PMA-SYN-8101',
            'prc_number' => '0098101',
            'contact_email' => 'eligible.profile@synthetic.acms.test',
        ]);
        $eligibleUser = User::factory()->forMember($eligibleMember)->create([
            'email' => 'eligible.verified@synthetic.acms.test',
        ]);
        AccountVerificationDecision::factory()
            ->forMember($eligibleMember)
            ->decidedBy($actor)
            ->forPurpose(AccountVerificationPurpose::AccountActivation)
            ->create([
                'target_email' => 'eligible.verified@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned,
                'status' => AccountVerificationDecisionStatus::Consumed,
                'uses_count' => 1,
                'consumed_at' => now()->utc()->subDay(),
                'consumed_by_user_id' => $eligibleUser->id,
            ]);

        $unactivatedMember = Member::factory()->create();
        User::factory()->forMember($unactivatedMember)->unactivated()->create([
            'email' => 'unactivated.member@synthetic.acms.test',
        ]);

        User::factory()->create([
            'member_id' => null,
            'email' => 'unlinked.outsider@synthetic.acms.test',
        ]);

        $closedMember = Member::factory()->create([
            'standing' => MemberStanding::Deceased,
            'closed_at' => now()->utc()->subDay(),
            'closed_by_user_id' => $actor->id,
            'closure_reason' => 'Synthetic closure',
            'closure_approval_reference' => 'SYN-CLOSE-8102',
        ]);
        User::factory()->forMember($closedMember)->create([
            'email' => 'closed.deceased@synthetic.acms.test',
        ]);

        $sharedOwner = Member::factory()->create([
            'contact_email' => 'shared.clinic@synthetic.acms.test',
        ]);
        $sharedOther = Member::factory()->create([
            'contact_email' => 'shared.clinic@synthetic.acms.test',
        ]);
        User::factory()->forMember($sharedOwner)->create([
            'email' => 'shared.clinic@synthetic.acms.test',
        ]);

        $secretaryMember = Member::factory()->create([
            'contact_email' => 'secretary.managed@synthetic.acms.test',
        ]);
        User::factory()->forMember($secretaryMember)->create([
            'email' => 'secretary.managed@synthetic.acms.test',
        ]);
        AccountVerificationDecision::factory()
            ->forMember($secretaryMember)
            ->decidedBy($actor)
            ->create([
                'target_email' => 'secretary.managed@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::ThirdPartyManaged,
                'status' => AccountVerificationDecisionStatus::Denied,
            ]);

        $staffOnlyUser = User::factory()->create([
            'member_id' => null,
            'email' => 'privileged.staff@synthetic.acms.test',
        ]);
        $staffOnlyUser->grantPermission(Permission::BrowseRoster);

        $dualRoleMember = Member::factory()->create();
        $dualRoleUser = User::factory()->forMember($dualRoleMember)->create([
            'email' => 'privileged.dual@synthetic.acms.test',
        ]);
        $dualRoleUser->grantPermission(Permission::VerifyPayments);

        $initialUserCount = User::query()->count();
        $initialMemberCount = Member::query()->count();
        $initialDecisionCount = AccountVerificationDecision::query()->count();
        $initialTokenCount = AccountHandoffToken::query()->count();
        $initialPermissionCount = UserPermission::query()->count();

        $loggedMessages = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        $scenarios = [
            'eligible.verified@synthetic.acms.test' => [false, AccountRecoveryRequestReason::EligibleVerifiedBinding],
            'unknown.person@synthetic.acms.test' => [true, AccountRecoveryRequestReason::UnknownContact],
            'unactivated.member@synthetic.acms.test' => [true, AccountRecoveryRequestReason::AccountNotActivated],
            'unlinked.outsider@synthetic.acms.test' => [true, AccountRecoveryRequestReason::UnlinkedAccount],
            'closed.deceased@synthetic.acms.test' => [true, AccountRecoveryRequestReason::ClosedMembership],
            'shared.clinic@synthetic.acms.test' => [true, AccountRecoveryRequestReason::SharedContactChannel],
            'secretary.managed@synthetic.acms.test' => [true, AccountRecoveryRequestReason::UnverifiedOrThirdPartyChannel],
            'bounced.mailbox@synthetic.acms.test' => [true, AccountRecoveryRequestReason::UnknownContact],
            'privileged.staff@synthetic.acms.test' => [true, AccountRecoveryRequestReason::PrivilegedAccountRequiresSeparateAuthority],
            'privileged.dual@synthetic.acms.test' => [true, AccountRecoveryRequestReason::PrivilegedAccountRequiresSeparateAuthority],
        ];

        $action = app(RequestAccountRecovery::class);
        $observedStatuses = [];

        foreach ($scenarios as $email => [$expectedAssisted, $expectedReason]) {
            $outcome = $action->execute($email);
            $this->assertSame($expectedAssisted, $outcome->routedToAssistedHandling, "Assisted routing mismatch for {$email}");
            $this->assertSame($expectedReason, $outcome->reason, "Reason mismatch for {$email}");

            $response = $this->post('/account-recovery', [
                'email' => '  '.strtoupper($email).'  ',
            ]);

            $response->assertRedirect('/account-recovery');
            $status = session('status');
            $this->assertIsString($status);
            $this->assertStringContainsString('assisted', strtolower($status));
            $observedStatuses[] = $status;

            $followUp = $this->get('/account-recovery');
            $followUp->assertOk();
            $followUp->assertDontSee($email);
            $followUp->assertDontSee('PMA-SYN-8101');
            $followUp->assertDontSee('0098101');
        }

        $this->assertCount(1, array_unique($observedStatuses));

        $this->assertSame($initialUserCount, User::query()->count());
        $this->assertSame($initialMemberCount, Member::query()->count());
        $this->assertSame($initialDecisionCount, AccountVerificationDecision::query()->count());
        $this->assertSame($initialTokenCount, AccountHandoffToken::query()->count());
        $this->assertSame($initialPermissionCount, UserPermission::query()->count());
        $this->assertNotNull($sharedOther->fresh());

        $combinedLogs = implode("\n", $loggedMessages);

        foreach (array_keys($scenarios) as $email) {
            $this->assertStringNotContainsString($email, $combinedLogs);
            $this->assertStringNotContainsString(strtoupper($email), $combinedLogs);
        }
        $this->assertStringNotContainsString('PMA-SYN-8101', $combinedLogs);
    }

    public function test_recovery_request_validates_email_input(): void
    {
        $this->post('/account-recovery', [
            'email' => 'not-an-email',
        ])->assertSessionHasErrors('email');

        $this->post('/account-recovery', [
            'email' => '',
        ])->assertSessionHasErrors('email');
    }
}
