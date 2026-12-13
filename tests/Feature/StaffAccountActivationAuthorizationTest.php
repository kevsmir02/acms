<?php

namespace Tests\Feature;

use App\Enums\AccountContactChannelOwnership;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationPermittedUse;
use App\Enums\AccountVerificationPurpose;
use App\Enums\MemberAdminEventType;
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

class StaffAccountActivationAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_activation_authorization_and_revocation_deny_guests_members_outsiders_and_staff_without_accounts_provision(): void
    {
        $unlinkedMember = Member::factory()->create();
        $authorizedActor = User::factory()->create(['member_id' => null]);
        $authorizedActor->grantPermission(Permission::ProvisionAccounts);

        $existingDecision = AccountVerificationDecision::factory()
            ->forMember($unlinkedMember)
            ->decidedBy($authorizedActor)
            ->create();
        AccountHandoffToken::factory()->forDecision($existingDecision)->create();

        $payload = [
            'target_email' => 'guest.blocked@synthetic.acms.test',
            'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
            'evidence_reference' => 'SYN-VERIFY-GUEST',
        ];

        $this->post("/staff/members/{$unlinkedMember->id}/account-activation", $payload)
            ->assertRedirect('/login');

        $this->post("/staff/members/{$unlinkedMember->id}/account-activation/{$existingDecision->id}/revoke", [
            'reason' => 'Guest attempt',
        ])->assertRedirect('/login');

        $designatedMember = Member::factory()->create([
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberAccount = User::factory()->forMember($designatedMember)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $rosterOnly = User::factory()->create(['member_id' => null]);
        $rosterOnly->grantPermission(Permission::BrowseRoster);

        $membersOnly = User::factory()->create(['member_id' => null]);
        $membersOnly->grantPermission(Permission::ManageMembers);

        foreach ([$memberAccount, $outsider, $rosterOnly, $membersOnly] as $actor) {
            $this->actingAs($actor)
                ->post("/staff/members/{$unlinkedMember->id}/account-activation", $payload)
                ->assertForbidden();

            $this->actingAs($actor)
                ->post('/staff/members/99999999/account-activation', $payload)
                ->assertForbidden();

            $this->actingAs($actor)
                ->post("/staff/members/{$unlinkedMember->id}/account-activation/{$existingDecision->id}/revoke", [
                    'reason' => 'Unauthorized revoke attempt',
                ])
                ->assertForbidden();
        }

        $this->assertSame(1, AccountVerificationDecision::query()->count());
        $this->assertSame(1, AccountHandoffToken::query()->count());
        $this->assertSame(AccountVerificationDecisionStatus::Approved, $existingDecision->fresh()?->status);
        $this->assertSame(0, MemberAdminEvent::query()->count());
    }

    public function test_authorized_staff_records_minimal_verification_decision_and_hashed_single_use_handoff_without_persisting_raw_token(): void
    {
        $member = Member::factory()->create([
            'contact_email' => 'original.contact@synthetic.acms.test',
        ]);

        $provisioner = User::factory()->create([
            'email' => 'provisioner@synthetic.acms.test',
            'member_id' => null,
        ]);
        $provisioner->grantPermission(Permission::BrowseRoster);
        $provisioner->grantPermission(Permission::ProvisionAccounts);

        $loggedMessages = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        $response = $this->actingAs($provisioner)
            ->post("/staff/members/{$member->id}/account-activation", [
                'target_email' => 'Verified.Login@Synthetic.ACMS.Test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-VERIFY-2026-101',
            ]);

        $response
            ->assertRedirect("/staff/members/{$member->id}")
            ->assertSessionHas('status')
            ->assertSessionHas('account_activation_handoff');

        /** @var array{decisionId: string, activationUrl: string, targetEmail: string, expiresAt: string, isSynthetic: bool} $handoff */
        $handoff = session('account_activation_handoff');
        $rawToken = basename((string) parse_url($handoff['activationUrl'], PHP_URL_PATH));

        $this->assertGreaterThanOrEqual(64, strlen($rawToken));
        $this->assertSame('verified.login@synthetic.acms.test', $handoff['targetEmail']);
        $this->assertTrue($handoff['isSynthetic']);

        $decision = AccountVerificationDecision::query()->where('member_id', $member->id)->firstOrFail();
        $this->assertSame($provisioner->id, $decision->actor_user_id);
        $this->assertSame(AccountVerificationPurpose::AccountActivation, $decision->purpose);
        $this->assertSame(AccountVerificationPermittedUse::SinglePasswordSetup, $decision->permitted_use);
        $this->assertSame('verified.login@synthetic.acms.test', $decision->target_email);
        $this->assertSame(AccountContactChannelOwnership::VerifiedMemberOwned, $decision->channel_ownership);
        $this->assertSame(AccountVerificationDecisionStatus::Approved, $decision->status);
        $this->assertSame('SYN-VERIFY-2026-101', $decision->evidence_reference);
        $this->assertTrue($decision->is_synthetic);
        $this->assertSame(1, $decision->max_uses);
        $this->assertSame(0, $decision->uses_count);

        $tokenRecord = AccountHandoffToken::query()
            ->where('verification_decision_id', $decision->id)
            ->firstOrFail();

        $this->assertSame(AccountHandoffToken::hashRawToken($rawToken), $tokenRecord->token_hash);
        $this->assertNotSame($rawToken, $tokenRecord->token_hash);
        $this->assertSame($member->id, $tokenRecord->member_id);
        $this->assertSame(AccountVerificationPurpose::AccountActivation, $tokenRecord->purpose);
        $this->assertSame('verified.login@synthetic.acms.test', $tokenRecord->target_email);

        $member->refresh();
        $this->assertSame('original.contact@synthetic.acms.test', $member->contact_email);
        $this->assertNull($member->signInAccount);

        $auditEvent = MemberAdminEvent::query()->where('member_id', $member->id)->firstOrFail();
        $this->assertSame($provisioner->id, $auditEvent->actor_user_id);
        $this->assertSame(MemberAdminEventType::AccountActivationAuthorized, $auditEvent->event_type);
        $this->assertSame(['account_activation'], $auditEvent->changed_fields);
        $this->assertSame('SYN-VERIFY-2026-101', $auditEvent->external_approval_reference);

        $serializedAudit = json_encode($auditEvent->toArray(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($rawToken, $serializedAudit);
        $this->assertStringNotContainsString($tokenRecord->token_hash, $serializedAudit);
        $this->assertStringNotContainsString('verified.login@synthetic.acms.test', $serializedAudit);

        $combinedLogs = implode("\n", $loggedMessages);
        $this->assertStringNotContainsString($rawToken, $combinedLogs);
        $this->assertStringNotContainsString($tokenRecord->token_hash, $combinedLogs);
        $this->assertStringNotContainsString('verified.login@synthetic.acms.test', $combinedLogs);

        $detailOnce = $this->actingAs($provisioner)->get("/staff/members/{$member->id}");
        $detailOnce
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/show')
                ->where('accountActivation.canIssue', true)
                ->where('accountActivation.isSyntheticMode', true)
                ->where('accountActivation.liveDeliveryAuthorized', false)
                ->where('accountActivation.activeDecision.id', (string) $decision->id)
                ->where('accountActivation.issuedHandoff.activationUrl', $handoff['activationUrl'])
            );

        $detailAfterReload = $this->actingAs($provisioner)->get("/staff/members/{$member->id}");
        $detailAfterReload
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/show')
                ->where('accountActivation.issuedHandoff', null)
            );
        $detailAfterReload->assertDontSee($rawToken);
        $detailAfterReload->assertDontSee($tokenRecord->token_hash);
    }

    public function test_authorization_rejects_unverified_shared_third_party_managed_cross_member_shared_duplicate_and_already_activated_cases_with_zero_writes(): void
    {
        $otherMember = Member::factory()->create([
            'contact_email' => 'shared.clinic@synthetic.acms.test',
        ]);
        $targetMember = Member::factory()->create([
            'contact_email' => 'shared.clinic@synthetic.acms.test',
        ]);
        $existingUser = User::factory()->create([
            'email' => 'taken.signin@synthetic.acms.test',
            'member_id' => null,
        ]);

        $provisioner = User::factory()->create(['member_id' => null]);
        $provisioner->grantPermission(Permission::ProvisionAccounts);

        foreach ([
            AccountContactChannelOwnership::Unverified->value,
            AccountContactChannelOwnership::Shared->value,
            AccountContactChannelOwnership::ThirdPartyManaged->value,
        ] as $ownership) {
            $this->actingAs($provisioner)
                ->post("/staff/members/{$targetMember->id}/account-activation", [
                    'target_email' => 'member.candidate@synthetic.acms.test',
                    'channel_ownership' => $ownership,
                    'evidence_reference' => 'SYN-VERIFY-DENIED',
                ])
                ->assertSessionHasErrors('channel_ownership');
        }

        $this->actingAs($provisioner)
            ->post("/staff/members/{$targetMember->id}/account-activation", [
                'target_email' => $otherMember->contact_email,
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-VERIFY-SHARED-CONTACT',
            ])
            ->assertSessionHasErrors('target_email');

        $this->actingAs($provisioner)
            ->post("/staff/members/{$targetMember->id}/account-activation", [
                'target_email' => $existingUser->email,
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-VERIFY-TAKEN-USER',
            ])
            ->assertSessionHasErrors('target_email');

        $this->assertSame(0, AccountVerificationDecision::query()->count());
        $this->assertSame(0, AccountHandoffToken::query()->count());
        $this->assertSame(0, MemberAdminEvent::query()->count());

        User::factory()->forMember($targetMember)->create([
            'email' => 'already.active@synthetic.acms.test',
        ]);

        $this->actingAs($provisioner)
            ->post("/staff/members/{$targetMember->id}/account-activation", [
                'target_email' => 'new.attempt@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-VERIFY-ALREADY-ACTIVE',
            ])
            ->assertSessionHasErrors('activation');

        $this->assertSame(0, AccountVerificationDecision::query()->count());
        $this->assertSame(0, AccountHandoffToken::query()->count());
    }

    public function test_issuing_new_activation_supersedes_prior_handoff_and_revocation_marks_decision_and_token_revoked(): void
    {
        $member = Member::factory()->create();
        $provisioner = User::factory()->create(['member_id' => null]);
        $provisioner->grantPermission(Permission::BrowseRoster);
        $provisioner->grantPermission(Permission::ProvisionAccounts);

        $this->actingAs($provisioner)
            ->post("/staff/members/{$member->id}/account-activation", [
                'target_email' => 'first.verified@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-VERIFY-FIRST',
            ])
            ->assertRedirect("/staff/members/{$member->id}");

        $firstDecision = AccountVerificationDecision::query()->firstOrFail();
        $firstToken = $firstDecision->handoffToken()->firstOrFail();

        $this->actingAs($provisioner)
            ->post("/staff/members/{$member->id}/account-activation", [
                'target_email' => 'second.verified@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-VERIFY-SECOND',
            ])
            ->assertRedirect("/staff/members/{$member->id}");

        $firstDecision->refresh();
        $firstToken->refresh();
        $this->assertSame(AccountVerificationDecisionStatus::Superseded, $firstDecision->status);
        $this->assertNotNull($firstDecision->revoked_at);
        $this->assertNotNull($firstToken->revoked_at);

        $secondDecision = AccountVerificationDecision::query()
            ->where('id', '!=', $firstDecision->id)
            ->firstOrFail();
        $secondToken = $secondDecision->handoffToken()->firstOrFail();
        $this->assertSame(AccountVerificationDecisionStatus::Approved, $secondDecision->status);
        $this->assertNull($secondToken->revoked_at);

        $this->actingAs($provisioner)
            ->post("/staff/members/{$member->id}/account-activation/{$secondDecision->id}/revoke", [
                'reason' => 'Member requested a different personal email address.',
            ])
            ->assertRedirect("/staff/members/{$member->id}")
            ->assertSessionHas('status');

        $secondDecision->refresh();
        $secondToken->refresh();
        $this->assertSame(AccountVerificationDecisionStatus::Revoked, $secondDecision->status);
        $this->assertSame($provisioner->id, $secondDecision->revoked_by_user_id);
        $this->assertSame('Member requested a different personal email address.', $secondDecision->revocation_reason);
        $this->assertNotNull($secondToken->revoked_at);

        $this->assertTrue(
            MemberAdminEvent::query()
                ->where('member_id', $member->id)
                ->where('event_type', MemberAdminEventType::AccountActivationRevoked)
                ->exists(),
        );
    }

    public function test_gate_05_refuses_activation_issuance_in_production_or_when_synthetic_mode_disabled_without_live_authority(): void
    {
        $member = Member::factory()->create();
        $provisioner = User::factory()->create(['member_id' => null]);
        $provisioner->grantPermission(Permission::ProvisionAccounts);

        config()->set('acms.synthetic_fixtures.enabled', false);
        config()->set('acms.account_activation.live_delivery_authorized', false);

        $this->actingAs($provisioner)
            ->post("/staff/members/{$member->id}/account-activation", [
                'target_email' => 'gated.disabled@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-VERIFY-GATED',
            ])
            ->assertForbidden();

        config()->set('acms.synthetic_fixtures.enabled', true);
        $this->app->detectEnvironment(static fn (): string => 'production');
        config()->set('app.env', 'production');

        $this->actingAs($provisioner)
            ->withSession(['_token' => 'prod-gate05-csrf'])
            ->post("/staff/members/{$member->id}/account-activation", [
                '_token' => 'prod-gate05-csrf',
                'target_email' => 'gated.prod@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-VERIFY-PROD',
            ])
            ->assertForbidden();

        $this->assertSame(0, AccountVerificationDecision::query()->count());
        $this->assertSame(0, AccountHandoffToken::query()->count());
    }
}
