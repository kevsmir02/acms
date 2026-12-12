<?php

namespace Tests\Feature;

use App\Enums\AccountAssistedVerificationMethod;
use App\Enums\AccountChannelFailureReason;
use App\Enums\AccountContactChannelOwnership;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationHandlingMode;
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
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffAssistedAccountAccessAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_assisted_account_access_denies_guests_members_outsiders_and_staff_without_accounts_assist_permission(): void
    {
        $targetMember = Member::factory()->create(['contact_email' => null]);
        $helper = User::factory()->create(['member_id' => null]);
        $helper->grantPermission(Permission::AssistAccountAccess);

        $existingDecision = AccountVerificationDecision::factory()
            ->forMember($targetMember)
            ->decidedBy($helper)
            ->assisted()
            ->create([
                'target_email' => 'existing.assisted@synthetic.acms.test',
            ]);
        AccountHandoffToken::factory()->forDecision($existingDecision)->create();

        $payload = [
            'purpose' => AccountVerificationPurpose::AccountActivation->value,
            'confirmed_member_id' => (string) $targetMember->id,
            'target_email' => 'assisted.denied@synthetic.acms.test',
            'channel_failure_reason' => AccountChannelFailureReason::MissingEmail->value,
            'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
            'evidence_reference' => 'SYN-ASSIST-DENY-01',
            'evidence_verified_at' => CarbonImmutable::now('UTC')->subMinutes(10)->toIso8601String(),
        ];

        $this->post("/staff/members/{$targetMember->id}/assisted-account-access", $payload)
            ->assertRedirect('/login');

        $this->post("/staff/members/{$targetMember->id}/assisted-account-access/{$existingDecision->id}/revoke", [
            'reason' => 'Guest revoke attempt',
        ])->assertRedirect('/login');

        $designatedMember = Member::factory()->create([
            'designations' => ['Past President', 'Officer'],
        ]);
        $designatedMemberAccount = User::factory()->forMember($designatedMember)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $rosterOnly = User::factory()->create(['member_id' => null]);
        $rosterOnly->grantPermission(Permission::BrowseRoster);

        $membersManager = User::factory()->create(['member_id' => null]);
        $membersManager->grantPermission(Permission::BrowseRoster);
        $membersManager->grantPermission(Permission::ManageMembers);

        $accountProvisioner = User::factory()->create(['member_id' => null]);
        $accountProvisioner->grantPermission(Permission::BrowseRoster);
        $accountProvisioner->grantPermission(Permission::ProvisionAccounts);

        $paymentVerifier = User::factory()->create(['member_id' => null]);
        $paymentVerifier->grantPermission(Permission::VerifyPayments);

        foreach ([
            $designatedMemberAccount,
            $outsider,
            $rosterOnly,
            $membersManager,
            $accountProvisioner,
            $paymentVerifier,
        ] as $unauthorizedActor) {
            $this->actingAs($unauthorizedActor)
                ->post("/staff/members/{$targetMember->id}/assisted-account-access", $payload)
                ->assertForbidden();

            $this->actingAs($unauthorizedActor)
                ->post('/staff/members/99999999/assisted-account-access', $payload)
                ->assertForbidden();

            $this->actingAs($unauthorizedActor)
                ->post("/staff/members/{$targetMember->id}/assisted-account-access/{$existingDecision->id}/revoke", [
                    'reason' => 'Unauthorized revoke attempt',
                ])
                ->assertForbidden();
        }

        $this->assertSame(1, AccountVerificationDecision::query()->count());
        $this->assertSame(1, AccountHandoffToken::query()->count());
        $this->assertSame(AccountVerificationDecisionStatus::Approved, $existingDecision->fresh()?->status);
        $this->assertSame(0, MemberAdminEvent::query()->count());
    }

    public function test_permitted_helper_can_authorize_assisted_activation_for_missing_email_without_exposing_password_or_logging_token(): void
    {
        $helper = User::factory()->create([
            'email' => 'helper.authz@synthetic.acms.test',
            'member_id' => null,
        ]);
        $helper->grantPermission(Permission::BrowseRoster);
        $helper->grantPermission(Permission::AssistAccountAccess);

        $member = Member::factory()->create([
            'contact_email' => null,
        ]);

        $verifiedAt = CarbonImmutable::now('UTC')->subMinutes(15);

        $loggedMessages = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        $response = $this->actingAs($helper)
            ->post("/staff/members/{$member->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'confirmed_member_id' => (string) $member->id,
                'target_email' => '  Assisted.NoEmail@Synthetic.ACMS.Test  ',
                'channel_failure_reason' => AccountChannelFailureReason::MissingEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_reference' => 'SYN-ASSIST-ACT-2026-01',
                'evidence_verified_at' => $verifiedAt->toIso8601String(),
            ]);

        $response
            ->assertRedirect("/staff/members/{$member->id}")
            ->assertSessionHas('status', 'Assisted account activation handoff has been authorized.')
            ->assertSessionHas('assisted_account_access_handoff');

        /** @var array{memberId: string, decisionId: string, purpose: string, handoffUrl: string, targetEmail: string, expiresAt: string, isSynthetic: bool} $handoff */
        $handoff = session('assisted_account_access_handoff');
        $this->assertSame((string) $member->id, $handoff['memberId']);
        $this->assertSame(AccountVerificationPurpose::AccountActivation->value, $handoff['purpose']);
        $this->assertSame('assisted.noemail@synthetic.acms.test', $handoff['targetEmail']);
        $this->assertTrue($handoff['isSynthetic']);
        $this->assertStringContainsString('/activate-account/', $handoff['handoffUrl']);
        $this->assertArrayNotHasKey('password', $handoff);

        $rawToken = basename((string) parse_url($handoff['handoffUrl'], PHP_URL_PATH));
        $this->assertSame(64, strlen($rawToken));

        $decision = AccountVerificationDecision::query()->findOrFail((int) $handoff['decisionId']);
        $this->assertSame($helper->id, $decision->actor_user_id);
        $this->assertSame($member->id, $decision->member_id);
        $this->assertSame(AccountVerificationPurpose::AccountActivation, $decision->purpose);
        $this->assertSame(AccountVerificationPermittedUse::SinglePasswordSetup, $decision->permitted_use);
        $this->assertSame(AccountVerificationHandlingMode::Assisted, $decision->handling_mode);
        $this->assertSame(AccountContactChannelOwnership::Unverified, $decision->channel_ownership);
        $this->assertSame(AccountChannelFailureReason::MissingEmail, $decision->channel_failure_reason);
        $this->assertSame(AccountAssistedVerificationMethod::InPersonIdAndRosterMatch, $decision->verification_method);
        $this->assertSame('SYN-ASSIST-ACT-2026-01', $decision->evidence_reference);
        $this->assertNotNull($decision->evidence_verified_at);
        $this->assertSame(AccountVerificationDecisionStatus::Approved, $decision->status);
        $this->assertTrue($decision->is_synthetic);

        $token = AccountHandoffToken::query()
            ->where('verification_decision_id', $decision->id)
            ->firstOrFail();
        $this->assertSame(AccountHandoffToken::hashRawToken($rawToken), $token->token_hash);
        $this->assertNotSame($rawToken, $token->token_hash);
        $this->assertSame(AccountVerificationPurpose::AccountActivation, $token->purpose);
        $this->assertSame(AccountVerificationPermittedUse::SinglePasswordSetup, $token->permitted_use);

        $adminEvent = MemberAdminEvent::query()
            ->where('member_id', $member->id)
            ->where('event_type', MemberAdminEventType::AssistedAccountActivationAuthorized->value)
            ->firstOrFail();
        $this->assertSame($helper->id, $adminEvent->actor_user_id);
        $this->assertSame('SYN-ASSIST-ACT-2026-01', $adminEvent->external_approval_reference);
        $this->assertSame(['assisted_account_activation'], $adminEvent->changed_fields);

        foreach ($loggedMessages as $entry) {
            $this->assertStringNotContainsString($rawToken, $entry);
        }
    }

    public function test_permitted_helper_can_authorize_assisted_recovery_for_shared_or_secretary_managed_email(): void
    {
        $helper = User::factory()->create(['member_id' => null]);
        $helper->grantPermission(Permission::BrowseRoster);
        $helper->grantPermission(Permission::AssistAccountAccess);

        $sharedEmail = 'shared.clinic.desk@synthetic.acms.test';
        $memberA = Member::factory()->create(['contact_email' => $sharedEmail]);
        Member::factory()->create(['contact_email' => $sharedEmail]);

        User::factory()->forMember($memberA)->create([
            'email' => $sharedEmail,
        ]);

        $response = $this->actingAs($helper)
            ->post("/staff/members/{$memberA->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountRecovery->value,
                'confirmed_member_id' => (string) $memberA->id,
                'target_email' => $sharedEmail,
                'channel_failure_reason' => AccountChannelFailureReason::SharedEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::OfficialMemberCallback->value,
                'evidence_reference' => 'SYN-ASSIST-REC-SHARED-01',
                'evidence_verified_at' => CarbonImmutable::now('UTC')->subMinutes(5)->toIso8601String(),
            ]);

        $response
            ->assertRedirect("/staff/members/{$memberA->id}")
            ->assertSessionHas('status', 'Assisted account recovery handoff has been authorized.')
            ->assertSessionHas('assisted_account_access_handoff');

        /** @var array{memberId: string, decisionId: string, purpose: string, handoffUrl: string, targetEmail: string, isSynthetic: bool} $handoff */
        $handoff = session('assisted_account_access_handoff');
        $this->assertSame((string) $memberA->id, $handoff['memberId']);
        $this->assertSame(AccountVerificationPurpose::AccountRecovery->value, $handoff['purpose']);
        $this->assertSame($sharedEmail, $handoff['targetEmail']);
        $this->assertStringContainsString('/account-recovery/', $handoff['handoffUrl']);

        $decision = AccountVerificationDecision::query()->findOrFail((int) $handoff['decisionId']);
        $this->assertSame(AccountVerificationHandlingMode::Assisted, $decision->handling_mode);
        $this->assertSame(AccountContactChannelOwnership::Shared, $decision->channel_ownership);
        $this->assertSame(AccountChannelFailureReason::SharedEmail, $decision->channel_failure_reason);
        $this->assertSame(AccountAssistedVerificationMethod::OfficialMemberCallback, $decision->verification_method);

        $this->assertDatabaseHas('member_admin_events', [
            'member_id' => $memberA->id,
            'actor_user_id' => $helper->id,
            'event_type' => MemberAdminEventType::AssistedAccountRecoveryAuthorized->value,
            'external_approval_reference' => 'SYN-ASSIST-REC-SHARED-01',
        ]);
    }

    public function test_assisted_access_rejects_stale_or_future_evidence_missing_evidence_wrong_member_closed_member_and_privileged_accounts_with_zero_writes(): void
    {
        $helper = User::factory()->create(['member_id' => null]);
        $helper->grantPermission(Permission::BrowseRoster);
        $helper->grantPermission(Permission::AssistAccountAccess);

        $unlinkedMember = Member::factory()->create(['contact_email' => null]);
        $otherMember = Member::factory()->create(['contact_email' => 'other.member.contact@synthetic.acms.test']);
        $otherUser = User::factory()->forMember($otherMember)->create([
            'email' => 'other.member.signin@synthetic.acms.test',
        ]);

        $closedMember = Member::factory()->create([
            'standing' => MemberStanding::Deceased,
            'closed_at' => CarbonImmutable::now('UTC')->subDay(),
            'closure_reason' => 'Synthetic documented closure',
            'closure_approval_reference' => 'SYN-CLOSE-01',
        ]);

        $privilegedMember = Member::factory()->create();
        $privilegedUser = User::factory()->forMember($privilegedMember)->create([
            'email' => 'privileged.dual@synthetic.acms.test',
        ]);
        $privilegedUser->grantPermission(Permission::VerifyPayments);

        $unactivatedPrivilegedMember = Member::factory()->create();
        $unactivatedPrivilegedUser = User::factory()->forMember($unactivatedPrivilegedMember)->unactivated()->create([
            'email' => 'unactivated.priv@synthetic.acms.test',
        ]);
        $unactivatedPrivilegedUser->grantPermission(Permission::BrowseRoster);

        $freshVerifiedAt = CarbonImmutable::now('UTC')->subMinutes(10)->toIso8601String();
        $staleVerifiedAt = CarbonImmutable::now('UTC')->subHours(25)->toIso8601String();
        $futureVerifiedAt = CarbonImmutable::now('UTC')->addMinutes(15)->toIso8601String();

        $this->actingAs($helper)
            ->post("/staff/members/{$unlinkedMember->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'confirmed_member_id' => (string) $unlinkedMember->id,
                'target_email' => 'stale.evidence@synthetic.acms.test',
                'channel_failure_reason' => AccountChannelFailureReason::MissingEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_reference' => 'SYN-STALE-01',
                'evidence_verified_at' => $staleVerifiedAt,
            ])
            ->assertSessionHasErrors('evidence_verified_at');

        $this->actingAs($helper)
            ->post("/staff/members/{$unlinkedMember->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'confirmed_member_id' => (string) $unlinkedMember->id,
                'target_email' => 'future.evidence@synthetic.acms.test',
                'channel_failure_reason' => AccountChannelFailureReason::MissingEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_reference' => 'SYN-FUTURE-01',
                'evidence_verified_at' => $futureVerifiedAt,
            ])
            ->assertSessionHasErrors('evidence_verified_at');

        $this->actingAs($helper)
            ->post("/staff/members/{$unlinkedMember->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'confirmed_member_id' => (string) $unlinkedMember->id,
                'target_email' => 'missing.evidence@synthetic.acms.test',
                'channel_failure_reason' => AccountChannelFailureReason::MissingEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_reference' => '  ',
                'evidence_verified_at' => $freshVerifiedAt,
            ])
            ->assertSessionHasErrors('evidence_reference');

        $this->actingAs($helper)
            ->post("/staff/members/{$unlinkedMember->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'confirmed_member_id' => (string) $otherMember->id,
                'target_email' => 'wrong.subject@synthetic.acms.test',
                'channel_failure_reason' => AccountChannelFailureReason::MissingEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_reference' => 'SYN-WRONG-MEMBER',
                'evidence_verified_at' => $freshVerifiedAt,
            ])
            ->assertSessionHasErrors('confirmed_member_id');

        $this->actingAs($helper)
            ->post("/staff/members/{$unlinkedMember->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'confirmed_member_id' => (string) $unlinkedMember->id,
                'target_email' => $otherUser->email,
                'channel_failure_reason' => AccountChannelFailureReason::MissingEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_reference' => 'SYN-COLLIDE-USER',
                'evidence_verified_at' => $freshVerifiedAt,
            ])
            ->assertSessionHasErrors('target_email');

        $this->actingAs($helper)
            ->post("/staff/members/{$unlinkedMember->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'confirmed_member_id' => (string) $unlinkedMember->id,
                'target_email' => 'other.member.contact@synthetic.acms.test',
                'channel_failure_reason' => AccountChannelFailureReason::SharedEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_reference' => 'SYN-COLLIDE-CONTACT',
                'evidence_verified_at' => $freshVerifiedAt,
            ])
            ->assertSessionHasErrors('target_email');

        $this->actingAs($helper)
            ->post("/staff/members/{$otherMember->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountRecovery->value,
                'confirmed_member_id' => (string) $otherMember->id,
                'target_email' => 'different.email@synthetic.acms.test',
                'channel_failure_reason' => AccountChannelFailureReason::InaccessibleEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::OfficialMemberCallback->value,
                'evidence_reference' => 'SYN-REC-WRONG-EMAIL',
                'evidence_verified_at' => $freshVerifiedAt,
            ])
            ->assertSessionHasErrors('target_email');

        $this->actingAs($helper)
            ->post("/staff/members/{$otherMember->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'confirmed_member_id' => (string) $otherMember->id,
                'target_email' => 'already.active@synthetic.acms.test',
                'channel_failure_reason' => AccountChannelFailureReason::InaccessibleEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_reference' => 'SYN-ACT-ALREADY-ACTIVE',
                'evidence_verified_at' => $freshVerifiedAt,
            ])
            ->assertSessionHasErrors('assisted_access');

        $this->actingAs($helper)
            ->post("/staff/members/{$unlinkedMember->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountRecovery->value,
                'confirmed_member_id' => (string) $unlinkedMember->id,
                'target_email' => 'no.account.yet@synthetic.acms.test',
                'channel_failure_reason' => AccountChannelFailureReason::MissingEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_reference' => 'SYN-REC-NO-ACCOUNT',
                'evidence_verified_at' => $freshVerifiedAt,
            ])
            ->assertSessionHasErrors('assisted_access');

        $this->actingAs($helper)
            ->post("/staff/members/{$closedMember->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'confirmed_member_id' => (string) $closedMember->id,
                'target_email' => 'closed.member@synthetic.acms.test',
                'channel_failure_reason' => AccountChannelFailureReason::MissingEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_reference' => 'SYN-CLOSED-DENY',
                'evidence_verified_at' => $freshVerifiedAt,
            ])
            ->assertSessionHasErrors('assisted_access');

        $this->actingAs($helper)
            ->post("/staff/members/{$privilegedMember->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountRecovery->value,
                'confirmed_member_id' => (string) $privilegedMember->id,
                'target_email' => 'privileged.dual@synthetic.acms.test',
                'channel_failure_reason' => AccountChannelFailureReason::InaccessibleEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_reference' => 'SYN-PRIV-REC-DENY',
                'evidence_verified_at' => $freshVerifiedAt,
            ])
            ->assertSessionHasErrors('assisted_access');

        $this->actingAs($helper)
            ->post("/staff/members/{$unactivatedPrivilegedMember->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'confirmed_member_id' => (string) $unactivatedPrivilegedMember->id,
                'target_email' => 'unactivated.priv@synthetic.acms.test',
                'channel_failure_reason' => AccountChannelFailureReason::InaccessibleEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_reference' => 'SYN-PRIV-ACT-DENY',
                'evidence_verified_at' => $freshVerifiedAt,
            ])
            ->assertSessionHasErrors('assisted_access');

        $this->assertSame(0, AccountVerificationDecision::query()->count());
        $this->assertSame(0, AccountHandoffToken::query()->count());
        $this->assertSame(0, MemberAdminEvent::query()->count());
    }

    public function test_assisted_access_enforces_gate_05_live_hold_and_handling_mode_revocation_isolation(): void
    {
        $helper = User::factory()->create(['member_id' => null]);
        $helper->grantPermission(Permission::BrowseRoster);
        $helper->grantPermission(Permission::AssistAccountAccess);

        $provisioner = User::factory()->create(['member_id' => null]);
        $provisioner->grantPermission(Permission::BrowseRoster);
        $provisioner->grantPermission(Permission::ProvisionAccounts);

        $memberA = Member::factory()->create(['contact_email' => null]);
        $memberB = Member::factory()->create(['contact_email' => null]);

        config()->set('acms.account_activation.live_delivery_authorized', false);
        config()->set('acms.synthetic_fixtures.enabled', false);

        $this->actingAs($helper)
            ->post("/staff/members/{$memberA->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'confirmed_member_id' => (string) $memberA->id,
                'target_email' => 'gate05.blocked@synthetic.acms.test',
                'channel_failure_reason' => AccountChannelFailureReason::MissingEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_reference' => 'SYN-GATE05-BLOCK',
                'evidence_verified_at' => CarbonImmutable::now('UTC')->subMinutes(5)->toIso8601String(),
            ])
            ->assertForbidden();

        $this->assertSame(0, AccountVerificationDecision::query()->count());

        config()->set('acms.synthetic_fixtures.enabled', true);

        $selfServiceDecision = AccountVerificationDecision::factory()
            ->forMember($memberB)
            ->decidedBy($provisioner)
            ->create([
                'target_email' => 'selfservice.isolated@synthetic.acms.test',
            ]);
        AccountHandoffToken::factory()->forDecision($selfServiceDecision)->create();

        $this->actingAs($helper)
            ->post("/staff/members/{$memberB->id}/assisted-account-access/{$selfServiceDecision->id}/revoke", [
                'reason' => 'Helper trying to revoke self-service decision',
            ])
            ->assertSessionHasErrors('assisted_access');

        $this->assertSame(AccountVerificationDecisionStatus::Approved, $selfServiceDecision->fresh()?->status);

        $this->actingAs($helper)
            ->post("/staff/members/{$memberA->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'confirmed_member_id' => (string) $memberA->id,
                'target_email' => 'assisted.first@synthetic.acms.test',
                'channel_failure_reason' => AccountChannelFailureReason::MissingEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_reference' => 'SYN-ASSIST-FIRST',
                'evidence_verified_at' => CarbonImmutable::now('UTC')->subMinutes(10)->toIso8601String(),
            ])
            ->assertRedirect("/staff/members/{$memberA->id}");

        $firstDecision = AccountVerificationDecision::query()
            ->where('member_id', $memberA->id)
            ->firstOrFail();

        $this->actingAs($helper)
            ->post("/staff/members/{$memberA->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'confirmed_member_id' => (string) $memberA->id,
                'target_email' => 'assisted.second@synthetic.acms.test',
                'channel_failure_reason' => AccountChannelFailureReason::MissingEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::SignedWrittenRequest->value,
                'evidence_reference' => 'SYN-ASSIST-SECOND',
                'evidence_verified_at' => CarbonImmutable::now('UTC')->subMinutes(2)->toIso8601String(),
            ])
            ->assertRedirect("/staff/members/{$memberA->id}");

        $this->assertSame(AccountVerificationDecisionStatus::Superseded, $firstDecision->fresh()?->status);
        $this->assertNotNull($firstDecision->handoffToken?->fresh()?->revoked_at);

        $secondDecision = AccountVerificationDecision::query()
            ->where('member_id', $memberA->id)
            ->where('status', AccountVerificationDecisionStatus::Approved->value)
            ->firstOrFail();

        $this->actingAs($helper)
            ->post("/staff/members/{$memberB->id}/assisted-account-access/{$secondDecision->id}/revoke", [
                'reason' => 'Wrong member revoke',
            ])
            ->assertSessionHasErrors('assisted_access');

        $this->actingAs($provisioner)
            ->post("/staff/members/{$memberA->id}/account-activation/{$secondDecision->id}/revoke", [
                'reason' => 'Provisioner trying to revoke assisted decision',
            ])
            ->assertSessionHasErrors('activation');

        $this->assertSame(AccountVerificationDecisionStatus::Approved, $secondDecision->fresh()?->status);

        $this->actingAs($helper)
            ->post("/staff/members/{$memberA->id}/assisted-account-access/{$secondDecision->id}/revoke", [
                'reason' => 'Member requested postponement',
            ])
            ->assertRedirect("/staff/members/{$memberA->id}")
            ->assertSessionHas('status', 'Assisted account access handoff has been revoked.');

        $this->assertSame(AccountVerificationDecisionStatus::Revoked, $secondDecision->fresh()?->status);
        $this->assertNotNull($secondDecision->handoffToken?->fresh()?->revoked_at);
        $this->assertDatabaseHas('member_admin_events', [
            'member_id' => $memberA->id,
            'actor_user_id' => $helper->id,
            'event_type' => MemberAdminEventType::AssistedAccountActivationRevoked->value,
            'external_approval_reference' => 'SYN-ASSIST-SECOND',
        ]);
    }

    public function test_staff_member_detail_page_gates_assisted_account_access_props_strictly_by_accounts_assist_permission(): void
    {
        $member = Member::factory()->create(['contact_email' => null]);

        $provisioner = User::factory()->create(['member_id' => null]);
        $provisioner->grantPermission(Permission::BrowseRoster);
        $provisioner->grantPermission(Permission::ManageMembers);
        $provisioner->grantPermission(Permission::ProvisionAccounts);

        $helper = User::factory()->create(['member_id' => null]);
        $helper->grantPermission(Permission::BrowseRoster);
        $helper->grantPermission(Permission::AssistAccountAccess);

        $this->actingAs($provisioner)
            ->get("/staff/members/{$member->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/show')
                ->where('auth.account.canProvisionAccounts', true)
                ->where('auth.account.canAssistAccountAccess', false)
                ->where('assistedAccountAccess', null)
            );

        $this->actingAs($helper)
            ->get("/staff/members/{$member->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/show')
                ->where('auth.account.canProvisionAccounts', false)
                ->where('auth.account.canAssistAccountAccess', true)
                ->where('accountActivation', null)
                ->where('accountRecovery', null)
                ->where('accountProvisioning', null)
                ->where('assistedAccountAccess.canIssue', true)
                ->where('assistedAccountAccess.recommendedPurpose', AccountVerificationPurpose::AccountActivation->value)
            );
    }
}
