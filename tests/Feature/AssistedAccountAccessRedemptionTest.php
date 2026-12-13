<?php

namespace Tests\Feature;

use App\Actions\Accounts\AuthorizeAssistedAccountAccess;
use App\Actions\Accounts\RequestAccountRecovery;
use App\Enums\AccountAssistedVerificationMethod;
use App\Enums\AccountChannelFailureReason;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationHandlingMode;
use App\Enums\AccountVerificationPurpose;
use App\Enums\MemberStanding;
use App\Enums\Permission;
use App\Models\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AssistedAccountAccessRedemptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_without_contact_email_can_complete_assisted_activation_without_upgrading_channel_to_self_service(): void
    {
        $helper = User::factory()->create(['member_id' => null]);
        $helper->grantPermission(Permission::AssistAccountAccess);

        $member = Member::factory()->create([
            'first_name' => 'Lourdes',
            'last_name' => 'Navarro',
            'pma_number' => 'PMA-SYN-3101',
            'prc_number' => '0093101',
            'contact_email' => null,
        ]);

        $authorized = app(AuthorizeAssistedAccountAccess::class)->execute(
            actor: $helper,
            member: $member,
            confirmedMemberId: $member->id,
            purpose: AccountVerificationPurpose::AccountActivation,
            targetEmail: 'lourdes.navarro.assisted@synthetic.acms.test',
            channelFailureReason: AccountChannelFailureReason::MissingEmail,
            verificationMethod: AccountAssistedVerificationMethod::InPersonIdAndRosterMatch,
            evidenceReference: 'SYN-ASSIST-ACT-REDEEM-01',
            evidenceVerifiedAt: CarbonImmutable::now('UTC')->subMinutes(5),
        );

        $this->actingAs($helper)
            ->get("/activate-account/{$authorized->rawToken}")
            ->assertRedirect();

        auth()->logout();

        $this->get("/activate-account/{$authorized->rawToken}")
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/activate-account')
                ->where('tokenValid', true)
                ->where('verifiedEmail', 'lourdes.navarro.assisted@synthetic.acms.test')
                ->where('isSynthetic', true)
                ->where('handlingMode', AccountVerificationHandlingMode::Assisted->value)
            );

        $this->post('/activate-account', [
            'token' => $authorized->rawToken,
            'password' => 'PMA-SYN-3101-bad-pass',
            'password_confirmation' => 'PMA-SYN-3101-bad-pass',
        ])->assertSessionHasErrors('password');

        $this->assertSame(0, User::query()->where('member_id', $member->id)->count());

        $this->post('/activate-account', [
            'token' => $authorized->rawToken,
            'password' => 'LourdesPrivateSecret!2026',
            'password_confirmation' => 'LourdesPrivateSecret!2026',
        ])
            ->assertRedirect('/profile')
            ->assertSessionHas('status');

        $activatedUser = User::query()
            ->where('member_id', $member->id)
            ->firstOrFail();

        $this->assertSame('lourdes.navarro.assisted@synthetic.acms.test', $activatedUser->email);
        $this->assertTrue($activatedUser->isActivated());
        $this->assertNull($activatedUser->email_verified_at);
        $this->assertTrue(Hash::check('LourdesPrivateSecret!2026', $activatedUser->password));
        $this->assertAuthenticatedAs($activatedUser);

        $decision = $authorized->decision->fresh();
        $this->assertSame(AccountVerificationDecisionStatus::Consumed, $decision?->status);
        $this->assertSame(1, $decision?->uses_count);
        $this->assertSame($activatedUser->id, $decision?->consumed_by_user_id);
        $this->assertNotNull($authorized->handoffToken->fresh()?->redeemed_at);

        $recoveryOutcome = app(RequestAccountRecovery::class)->execute($activatedUser->email);
        $this->assertTrue($recoveryOutcome->routedToAssistedHandling);

        $this->post('/logout')->assertRedirect('/login');

        $this->get("/activate-account/{$authorized->rawToken}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/activate-account')
                ->where('tokenValid', false)
            );

        $this->post('/activate-account', [
            'token' => $authorized->rawToken,
            'password' => 'ReplayAttemptSecret!2026',
            'password_confirmation' => 'ReplayAttemptSecret!2026',
        ])
            ->assertRedirect("/activate-account/{$authorized->rawToken}")
            ->assertSessionHasErrors('token');

        $this->assertTrue(Hash::check('LourdesPrivateSecret!2026', $activatedUser->fresh()->password));
    }

    public function test_member_with_shared_contact_email_can_complete_assisted_recovery_invalidating_prior_sessions_and_preserving_identity(): void
    {
        $helper = User::factory()->create(['member_id' => null]);
        $helper->grantPermission(Permission::AssistAccountAccess);

        $sharedEmail = 'shared.clinic.recovery@synthetic.acms.test';
        $memberA = Member::factory()->create([
            'first_name' => 'Rafael',
            'last_name' => 'Bautista',
            'pma_number' => 'PMA-SYN-3201',
            'prc_number' => '0093201',
            'contact_email' => $sharedEmail,
        ]);
        $memberB = Member::factory()->create([
            'contact_email' => $sharedEmail,
        ]);

        $accountA = User::factory()->forMember($memberA)->create([
            'email' => $sharedEmail,
            'password' => 'InitialSharedSecret!2026',
            'remember_token' => 'prior-assisted-remember-token',
        ]);
        $accountB = User::factory()->forMember($memberB)->create([
            'email' => 'member.b.distinct@synthetic.acms.test',
        ]);

        DB::table('sessions')->insert([
            [
                'id' => 'assisted-prior-session-a',
                'user_id' => $accountA->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Synthetic/1.0',
                'payload' => base64_encode('session-a'),
                'last_activity' => time(),
            ],
            [
                'id' => 'assisted-prior-session-b',
                'user_id' => $accountB->id,
                'ip_address' => '127.0.0.2',
                'user_agent' => 'Synthetic/2.0',
                'payload' => base64_encode('session-b'),
                'last_activity' => time(),
            ],
        ]);

        $authorized = app(AuthorizeAssistedAccountAccess::class)->execute(
            actor: $helper,
            member: $memberA,
            confirmedMemberId: $memberA->id,
            purpose: AccountVerificationPurpose::AccountRecovery,
            targetEmail: $sharedEmail,
            channelFailureReason: AccountChannelFailureReason::SharedEmail,
            verificationMethod: AccountAssistedVerificationMethod::OfficialMemberCallback,
            evidenceReference: 'SYN-ASSIST-REC-REDEEM-01',
            evidenceVerifiedAt: CarbonImmutable::now('UTC')->subMinutes(3),
        );

        $this->get("/account-recovery/{$authorized->rawToken}")
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/recover-account')
                ->where('tokenValid', true)
                ->where('verifiedEmail', $sharedEmail)
                ->where('isSynthetic', true)
                ->where('handlingMode', AccountVerificationHandlingMode::Assisted->value)
            );

        $this->post('/account-recovery/reset', [
            'token' => $authorized->rawToken,
            'password' => 'RafaelRecoveredPrivate!2026',
            'password_confirmation' => 'RafaelRecoveredPrivate!2026',
        ])
            ->assertRedirect('/login')
            ->assertSessionHas('status');

        $refreshedA = $accountA->fresh();
        $this->assertNotNull($refreshedA);
        $this->assertSame($memberA->id, $refreshedA->member_id);
        $this->assertSame($sharedEmail, $refreshedA->email);
        $this->assertTrue(Hash::check('RafaelRecoveredPrivate!2026', $refreshedA->password));
        $this->assertFalse(Hash::check('InitialSharedSecret!2026', $refreshedA->password));
        $this->assertNotSame('prior-assisted-remember-token', $refreshedA->remember_token);

        $this->assertSame(0, DB::table('sessions')->where('user_id', $accountA->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('id', 'assisted-prior-session-b')->count());

        $this->assertSame(AccountVerificationDecisionStatus::Consumed, $authorized->decision->fresh()?->status);
        $this->assertNotNull($authorized->handoffToken->fresh()?->redeemed_at);

        $this->post('/login', [
            'email' => $sharedEmail,
            'password' => 'RafaelRecoveredPrivate!2026',
        ])->assertRedirect('/profile');

        $this->assertAuthenticatedAs($refreshedA);
    }

    public function test_assisted_tokens_block_purpose_substitution_revocation_expiry_closure_privilege_escalation_and_non_synthetic_redemption(): void
    {
        $helper = User::factory()->create(['member_id' => null]);
        $helper->grantPermission(Permission::AssistAccountAccess);

        $unlinkedMember = Member::factory()->create(['contact_email' => null]);
        $assistedActivation = app(AuthorizeAssistedAccountAccess::class)->execute(
            actor: $helper,
            member: $unlinkedMember,
            confirmedMemberId: $unlinkedMember->id,
            purpose: AccountVerificationPurpose::AccountActivation,
            targetEmail: 'assisted.act.sub@synthetic.acms.test',
            channelFailureReason: AccountChannelFailureReason::MissingEmail,
            verificationMethod: AccountAssistedVerificationMethod::InPersonIdAndRosterMatch,
            evidenceReference: 'SYN-ASSIST-SUB-ACT',
            evidenceVerifiedAt: CarbonImmutable::now('UTC')->subMinutes(5),
        );

        $activeMember = Member::factory()->create();
        $activeAccount = User::factory()->forMember($activeMember)->create([
            'email' => 'assisted.rec.sub@synthetic.acms.test',
            'password' => 'BeforeSubSecret!2026',
        ]);
        $assistedRecovery = app(AuthorizeAssistedAccountAccess::class)->execute(
            actor: $helper,
            member: $activeMember,
            confirmedMemberId: $activeMember->id,
            purpose: AccountVerificationPurpose::AccountRecovery,
            targetEmail: 'assisted.rec.sub@synthetic.acms.test',
            channelFailureReason: AccountChannelFailureReason::ThirdPartyManagedEmail,
            verificationMethod: AccountAssistedVerificationMethod::SignedWrittenRequest,
            evidenceReference: 'SYN-ASSIST-SUB-REC',
            evidenceVerifiedAt: CarbonImmutable::now('UTC')->subMinutes(5),
        );

        $this->get("/account-recovery/{$assistedActivation->rawToken}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/recover-account')
                ->where('tokenValid', false)
            );

        $this->post('/account-recovery/reset', [
            'token' => $assistedActivation->rawToken,
            'password' => 'SubstitutedRecovery!2026',
            'password_confirmation' => 'SubstitutedRecovery!2026',
        ])->assertSessionHasErrors('token');

        $this->get("/activate-account/{$assistedRecovery->rawToken}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/activate-account')
                ->where('tokenValid', false)
            );

        $this->post('/activate-account', [
            'token' => $assistedRecovery->rawToken,
            'password' => 'SubstitutedActivation!2026',
            'password_confirmation' => 'SubstitutedActivation!2026',
        ])->assertSessionHasErrors('token');

        $activeAccount->grantPermission(Permission::BrowseRoster);

        $this->get("/account-recovery/{$assistedRecovery->rawToken}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/recover-account')
                ->where('tokenValid', false)
            );

        $this->post('/account-recovery/reset', [
            'token' => $assistedRecovery->rawToken,
            'password' => 'EscalatedPrivilege!2026',
            'password_confirmation' => 'EscalatedPrivilege!2026',
        ])->assertSessionHasErrors('token');

        $this->assertTrue(Hash::check('BeforeSubSecret!2026', $activeAccount->fresh()->password));

        config()->set('acms.synthetic_fixtures.enabled', false);

        $this->get("/activate-account/{$assistedActivation->rawToken}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/activate-account')
                ->where('tokenValid', false)
            );

        $this->post('/activate-account', [
            'token' => $assistedActivation->rawToken,
            'password' => 'SyntheticBlocked!2026',
            'password_confirmation' => 'SyntheticBlocked!2026',
        ])->assertSessionHasErrors('token');

        config()->set('acms.synthetic_fixtures.enabled', true);

        $unlinkedMember->update([
            'standing' => MemberStanding::Deceased,
            'closed_at' => CarbonImmutable::now('UTC'),
            'closure_reason' => 'Closed before redemption',
            'closure_approval_reference' => 'SYN-CLOSE-REDEEM',
        ]);

        $this->post('/activate-account', [
            'token' => $assistedActivation->rawToken,
            'password' => 'ClosedMemberBlocked!2026',
            'password_confirmation' => 'ClosedMemberBlocked!2026',
        ])->assertSessionHasErrors('token');

        $this->assertSame(0, User::query()->where('member_id', $unlinkedMember->id)->count());
    }
}
