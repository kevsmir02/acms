<?php

namespace Tests\Feature;

use App\Actions\Accounts\AuthorizeMemberAccountActivation;
use App\Enums\AccountContactChannelOwnership;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationPermittedUse;
use App\Enums\AccountVerificationPurpose;
use App\Enums\MemberAdminEventType;
use App\Enums\MemberStanding;
use App\Enums\Permission;
use App\Models\AccountHandoffToken;
use App\Models\AccountVerificationDecision;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffAccountRecoveryAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_without_provision_accounts_permission_cannot_authorize_or_revoke_recovery(): void
    {
        $rosterStaff = User::factory()->create(['member_id' => null]);
        $rosterStaff->grantPermission(Permission::BrowseRoster);
        $rosterStaff->grantPermission(Permission::ManageMembers);

        $provisioner = User::factory()->create(['member_id' => null]);
        $provisioner->grantPermission(Permission::ProvisionAccounts);

        $member = Member::factory()->create();
        User::factory()->forMember($member)->create([
            'email' => 'member.blocked.authz@synthetic.acms.test',
        ]);

        $decision = AccountVerificationDecision::factory()
            ->forMember($member)
            ->decidedBy($provisioner)
            ->forPurpose(AccountVerificationPurpose::AccountRecovery)
            ->create([
                'target_email' => 'member.blocked.authz@synthetic.acms.test',
            ]);

        $this->actingAs($rosterStaff)
            ->post("/staff/members/{$member->id}/account-recovery", [
                'target_email' => 'member.blocked.authz@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-REC-UNAUTH',
            ])
            ->assertForbidden();

        $this->actingAs($rosterStaff)
            ->post("/staff/members/{$member->id}/account-recovery/{$decision->id}/revoke", [
                'reason' => 'Unauthorized revoke attempt',
            ])
            ->assertForbidden();

        $this->assertSame(1, AccountVerificationDecision::query()->count());
        $this->assertSame(AccountVerificationDecisionStatus::Approved, $decision->fresh()?->status);
    }

    public function test_authorized_staff_can_issue_supersede_and_revoke_verified_recovery_handoff_without_logging_secrets(): void
    {
        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::BrowseRoster);
        $staff->grantPermission(Permission::ProvisionAccounts);

        $member = Member::factory()->create([
            'contact_email' => 'member.profile.contact@synthetic.acms.test',
        ]);
        User::factory()->forMember($member)->create([
            'email' => 'member.bound.signin@synthetic.acms.test',
        ]);

        $loggedMessages = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        $firstResponse = $this->actingAs($staff)
            ->post("/staff/members/{$member->id}/account-recovery", [
                'target_email' => '  MEMBER.BOUND.SIGNIN@SYNTHETIC.ACMS.TEST  ',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-REC-VERIFY-101',
            ]);

        $firstResponse
            ->assertRedirect("/staff/members/{$member->id}")
            ->assertSessionHas('status', 'Verified account recovery handoff has been authorized.')
            ->assertSessionHas('account_recovery_handoff');

        /** @var array{memberId: string, decisionId: string, recoveryUrl: string, targetEmail: string, expiresAt: string, isSynthetic: bool} $firstHandoff */
        $firstHandoff = session('account_recovery_handoff');
        $this->assertSame((string) $member->id, $firstHandoff['memberId']);
        $this->assertSame('member.bound.signin@synthetic.acms.test', $firstHandoff['targetEmail']);
        $this->assertTrue($firstHandoff['isSynthetic']);
        $this->assertStringContainsString('/account-recovery/', $firstHandoff['recoveryUrl']);

        $rawTokenOne = (string) basename((string) parse_url($firstHandoff['recoveryUrl'], PHP_URL_PATH));
        $this->assertSame(64, strlen($rawTokenOne));

        $firstDecision = AccountVerificationDecision::query()->findOrFail((int) $firstHandoff['decisionId']);
        $this->assertSame(AccountVerificationPurpose::AccountRecovery, $firstDecision->purpose);
        $this->assertSame(AccountVerificationPermittedUse::SinglePasswordReset, $firstDecision->permitted_use);
        $this->assertSame(AccountContactChannelOwnership::VerifiedMemberOwned, $firstDecision->channel_ownership);
        $this->assertSame(AccountVerificationDecisionStatus::Approved, $firstDecision->status);
        $this->assertSame('SYN-REC-VERIFY-101', $firstDecision->evidence_reference);
        $this->assertTrue($firstDecision->is_synthetic);

        $firstToken = AccountHandoffToken::query()
            ->where('verification_decision_id', $firstDecision->id)
            ->firstOrFail();
        $this->assertSame(AccountVerificationPurpose::AccountRecovery, $firstToken->purpose);
        $this->assertSame(AccountVerificationPermittedUse::SinglePasswordReset, $firstToken->permitted_use);
        $this->assertSame(AccountHandoffToken::hashRawToken($rawTokenOne), $firstToken->token_hash);
        $this->assertNotSame($rawTokenOne, $firstToken->token_hash);

        $auditEvent = MemberAdminEvent::query()
            ->where('member_id', $member->id)
            ->where('event_type', MemberAdminEventType::AccountRecoveryAuthorized->value)
            ->first();
        $this->assertNotNull($auditEvent);
        $this->assertSame('SYN-REC-VERIFY-101', $auditEvent->external_approval_reference);
        $this->assertSame(['account_recovery'], $auditEvent->changed_fields);

        $secondResponse = $this->actingAs($staff)
            ->post("/staff/members/{$member->id}/account-recovery", [
                'target_email' => 'member.bound.signin@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-REC-VERIFY-102',
            ]);

        $secondResponse->assertRedirect("/staff/members/{$member->id}");
        /** @var array{decisionId: string, recoveryUrl: string} $secondHandoff */
        $secondHandoff = session('account_recovery_handoff');
        $secondDecision = AccountVerificationDecision::query()->findOrFail((int) $secondHandoff['decisionId']);

        $this->assertSame(AccountVerificationDecisionStatus::Superseded, $firstDecision->fresh()?->status);
        $this->assertNotNull($firstToken->fresh()?->revoked_at);
        $this->assertSame(AccountVerificationDecisionStatus::Approved, $secondDecision->status);

        $this->actingAs($staff)
            ->post("/staff/members/{$member->id}/account-activation/{$secondDecision->id}/revoke", [
                'reason' => 'Cross-purpose revoke must fail',
            ])
            ->assertSessionHasErrors('activation');
        $this->assertSame(AccountVerificationDecisionStatus::Approved, $secondDecision->fresh()?->status);

        $this->actingAs($staff)
            ->post("/staff/members/{$member->id}/account-recovery/{$secondDecision->id}/revoke", [
                'reason' => 'Member requested assisted cancellation.',
            ])
            ->assertRedirect("/staff/members/{$member->id}")
            ->assertSessionHas('status', 'Account recovery verification decision has been revoked.');

        $secondDecision->refresh();
        $this->assertSame(AccountVerificationDecisionStatus::Revoked, $secondDecision->status);
        $this->assertSame('Member requested assisted cancellation.', $secondDecision->revocation_reason);
        $this->assertNotNull($secondDecision->handoffToken?->revoked_at);

        $this->assertTrue(
            MemberAdminEvent::query()
                ->where('member_id', $member->id)
                ->where('event_type', MemberAdminEventType::AccountRecoveryRevoked->value)
                ->exists(),
        );

        $combinedLogs = implode("\n", $loggedMessages);
        $this->assertStringNotContainsString($rawTokenOne, $combinedLogs);
        $this->assertStringNotContainsString('member.bound.signin@synthetic.acms.test', $combinedLogs);
    }

    public function test_denies_inferred_privileged_recovery_for_dual_role_staff_account(): void
    {
        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::BrowseRoster);
        $staff->grantPermission(Permission::ProvisionAccounts);

        $officerMember = Member::factory()->create();
        $officerAccount = User::factory()->forMember($officerMember)->create([
            'email' => 'officer.dual@synthetic.acms.test',
        ]);
        $officerAccount->grantPermission(Permission::VerifyPayments);

        $this->actingAs($staff)
            ->post("/staff/members/{$officerMember->id}/account-recovery", [
                'target_email' => 'officer.dual@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-REC-PRIV-BLOCK',
            ])
            ->assertSessionHasErrors('recovery');

        $this->assertSame(0, AccountVerificationDecision::query()->count());
        $this->assertSame(0, AccountHandoffToken::query()->count());

        $this->actingAs($staff)
            ->get("/staff/members/{$officerMember->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/show')
                ->where('accountRecovery.hasActivatedSignInAccount', true)
                ->where('accountRecovery.hasPrivilegedStaffPermissions', true)
                ->where('accountRecovery.canIssue', false)
            );
    }

    public function test_denies_recovery_for_closed_unlinked_unactivated_mismatched_and_unsuitable_channels_with_zero_writes(): void
    {
        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::BrowseRoster);
        $staff->grantPermission(Permission::ProvisionAccounts);

        $closedMember = Member::factory()->create([
            'standing' => MemberStanding::Deceased,
            'closed_at' => now()->utc()->subDay(),
            'closed_by_user_id' => $staff->id,
            'closure_reason' => 'Synthetic closure',
            'closure_approval_reference' => 'SYN-CLOSE-9001',
        ]);
        User::factory()->forMember($closedMember)->create([
            'email' => 'closed.recovery@synthetic.acms.test',
        ]);

        $this->actingAs($staff)
            ->post("/staff/members/{$closedMember->id}/account-recovery", [
                'target_email' => 'closed.recovery@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-REC-CLOSED',
            ])
            ->assertSessionHasErrors('recovery');

        $unlinkedMember = Member::factory()->create();
        $this->actingAs($staff)
            ->post("/staff/members/{$unlinkedMember->id}/account-recovery", [
                'target_email' => 'no.account@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-REC-NOACCT',
            ])
            ->assertSessionHasErrors('recovery');

        $unactivatedMember = Member::factory()->create();
        User::factory()->forMember($unactivatedMember)->unactivated()->create([
            'email' => 'unactivated.recovery@synthetic.acms.test',
        ]);
        $this->actingAs($staff)
            ->post("/staff/members/{$unactivatedMember->id}/account-recovery", [
                'target_email' => 'unactivated.recovery@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-REC-UNACT',
            ])
            ->assertSessionHasErrors('recovery');

        $activeMember = Member::factory()->create();
        User::factory()->forMember($activeMember)->create([
            'email' => 'bound.original@synthetic.acms.test',
        ]);

        $this->actingAs($staff)
            ->post("/staff/members/{$activeMember->id}/account-recovery", [
                'target_email' => 'different.email@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-REC-MISMATCH',
            ])
            ->assertSessionHasErrors('target_email');

        foreach ([
            AccountContactChannelOwnership::Unverified,
            AccountContactChannelOwnership::Shared,
            AccountContactChannelOwnership::ThirdPartyManaged,
        ] as $disallowedOwnership) {
            $this->actingAs($staff)
                ->post("/staff/members/{$activeMember->id}/account-recovery", [
                    'target_email' => 'bound.original@synthetic.acms.test',
                    'channel_ownership' => $disallowedOwnership->value,
                    'evidence_reference' => 'SYN-REC-DISALLOWED',
                ])
                ->assertSessionHasErrors('channel_ownership');
        }

        Member::factory()->create([
            'contact_email' => 'bound.original@synthetic.acms.test',
        ]);

        $this->actingAs($staff)
            ->post("/staff/members/{$activeMember->id}/account-recovery", [
                'target_email' => 'bound.original@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-REC-SHARED',
            ])
            ->assertSessionHasErrors('target_email');

        $this->assertSame(0, AccountVerificationDecision::query()->count());
        $this->assertSame(0, AccountHandoffToken::query()->count());
    }

    public function test_denies_recovery_issuance_when_gate_05_and_synthetic_mode_are_both_disabled(): void
    {
        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::BrowseRoster);
        $staff->grantPermission(Permission::ProvisionAccounts);

        $member = Member::factory()->create();
        User::factory()->forMember($member)->create([
            'email' => 'gated.recovery@synthetic.acms.test',
        ]);

        config([
            'acms.synthetic_fixtures.enabled' => false,
            'acms.account_activation.live_delivery_authorized' => false,
        ]);

        $this->actingAs($staff)
            ->post("/staff/members/{$member->id}/account-recovery", [
                'target_email' => 'gated.recovery@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-REC-GATE05',
            ])
            ->assertForbidden();

        $this->assertSame(0, AccountVerificationDecision::query()->count());
    }

    public function test_recovery_revoke_endpoint_rejects_activation_decision_substitution(): void
    {
        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::BrowseRoster);
        $staff->grantPermission(Permission::ProvisionAccounts);

        $member = Member::factory()->create();
        $activation = app(AuthorizeMemberAccountActivation::class)->execute(
            actor: $staff,
            member: $member,
            targetEmail: 'activation.only.revoke@synthetic.acms.test',
            channelOwnership: AccountContactChannelOwnership::VerifiedMemberOwned,
            evidenceReference: 'SYN-ACT-REVOKE-GUARD',
        );

        $this->actingAs($staff)
            ->post("/staff/members/{$member->id}/account-recovery/{$activation->decision->id}/revoke", [
                'reason' => 'Wrong endpoint revoke attempt',
            ])
            ->assertSessionHasErrors('recovery');

        $this->assertSame(AccountVerificationDecisionStatus::Approved, $activation->decision->fresh()?->status);
    }
}
