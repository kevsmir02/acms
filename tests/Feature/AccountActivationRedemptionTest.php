<?php

namespace Tests\Feature;

use App\Actions\Accounts\AuthorizeMemberAccountActivation;
use App\Enums\AccountContactChannelOwnership;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationPurpose;
use App\Enums\Permission;
use App\Models\AccountHandoffToken;
use App\Models\AccountVerificationDecision;
use App\Models\BalanceDefinition;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccountActivationRedemptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_activates_account_via_verified_handoff_preserving_member_history_distinct_contact_email_and_nonblocking_profile_access(): void
    {
        $member = Member::factory()
            ->withHistoricalProvenance(
                'synthetic-legacy-2026-12',
                'legacy_members',
                'syn-activation-101',
                'Life Member - Past President',
            )
            ->create([
                'first_name' => 'Elena',
                'last_name' => 'Santos',
                'pma_number' => 'PMA-SYN-5101',
                'prc_number' => '0095101',
                'contact_email' => 'elena.editable.contact@synthetic.acms.test',
                'phone' => null,
                'mailing_address' => null,
            ]);

        $balanceDefinition = BalanceDefinition::factory()->create([
            'title' => 'Prior Dues Arrears',
        ]);
        $obligation = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
        ]);

        $provisioner = User::factory()->create(['member_id' => null]);
        $provisioner->grantPermission(Permission::ProvisionAccounts);

        $authorized = app(AuthorizeMemberAccountActivation::class)->execute(
            actor: $provisioner,
            member: $member,
            targetEmail: 'elena.verified.signin@synthetic.acms.test',
            channelOwnership: AccountContactChannelOwnership::VerifiedMemberOwned,
            evidenceReference: 'SYN-VERIFY-2026-501',
        );

        $showResponse = $this->get("/activate-account/{$authorized->rawToken}");

        $showResponse
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/activate-account')
                ->where('tokenValid', true)
                ->where('verifiedEmail', 'elena.verified.signin@synthetic.acms.test')
                ->where('isSynthetic', true)
                ->missing('member')
            );
        $this->assertStringContainsString('no-store', (string) $showResponse->headers->get('Cache-Control'));
        $showResponse->assertDontSee('PMA-SYN-5101');
        $showResponse->assertDontSee('0095101');

        $loggedMessages = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        $plainPassword = 'FreshActivatedSecret!2026';

        $this->post('/activate-account', [
            'token' => $authorized->rawToken,
            'password' => $plainPassword,
            'password_confirmation' => $plainPassword,
        ])
            ->assertRedirect('/profile')
            ->assertSessionHas('status');

        $activatedUser = User::query()->where('member_id', $member->id)->firstOrFail();
        $this->assertAuthenticatedAs($activatedUser);
        $this->assertSame('elena.verified.signin@synthetic.acms.test', $activatedUser->email);
        $this->assertTrue($activatedUser->isActivated());
        $this->assertNotNull($activatedUser->email_verified_at);
        $this->assertNotSame($plainPassword, $activatedUser->getRawOriginal('password'));
        $this->assertTrue(Hash::check($plainPassword, $activatedUser->password));

        $decision = $authorized->decision->fresh();
        $tokenRecord = $authorized->handoffToken->fresh();
        $this->assertSame(AccountVerificationDecisionStatus::Consumed, $decision?->status);
        $this->assertSame(1, $decision?->uses_count);
        $this->assertSame($activatedUser->id, $decision?->consumed_by_user_id);
        $this->assertNotNull($decision?->consumed_at);
        $this->assertNotNull($tokenRecord?->redeemed_at);

        $member->refresh();
        $this->assertSame('elena.editable.contact@synthetic.acms.test', $member->contact_email);
        $this->assertSame('syn-activation-101', $member->legacy_source_record_ref);
        $this->assertSame('Life Member - Past President', $member->historical_classification);

        $combinedLogs = implode("\n", $loggedMessages);
        $this->assertStringNotContainsString($authorized->rawToken, $combinedLogs);
        $this->assertStringNotContainsString($plainPassword, $combinedLogs);
        $this->assertStringNotContainsString('elena.verified.signin@synthetic.acms.test', $combinedLogs);

        $this->get('/obligations')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/obligations')
                ->where('member.id', (string) $member->id)
                ->has('groups', 1)
                ->where('groups.0.obligations.0.id', (string) $obligation->id)
            );

        $this->patch('/profile', [
            'contact_email' => 'elena.new.clinic@synthetic.acms.test',
            'phone' => '+63 917 555 5101',
            'mailing_address' => '501 Synthetic Clinic Ave',
            'birth_date' => '1978-04-12',
            'field_of_practice' => 'Internal Medicine',
            'licence_expiry_date' => '2028-04-12',
        ])->assertRedirect('/profile');

        $this->assertSame('elena.new.clinic@synthetic.acms.test', $member->fresh()?->contact_email);
        $this->assertSame('elena.verified.signin@synthetic.acms.test', $activatedUser->fresh()?->email);

        $this->post('/logout')->assertRedirect('/login');

        $this->post('/activate-account', [
            'token' => $authorized->rawToken,
            'password' => 'SecondAttemptSecret!2026',
            'password_confirmation' => 'SecondAttemptSecret!2026',
        ])->assertSessionHasErrors('token');

        $this->assertGuest();
        $this->assertTrue(Hash::check($plainPassword, $activatedUser->fresh()->password));
    }

    public function test_dual_role_unactivated_account_preserves_permissions_and_lands_staff_first_upon_activation(): void
    {
        $member = Member::factory()->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
            'contact_email' => 'marco.contact@synthetic.acms.test',
            'phone' => null,
        ]);

        $preLinkedAccount = User::factory()
            ->forMember($member)
            ->unactivated()
            ->create([
                'email' => 'marco.prelinked@synthetic.acms.test',
                'email_verified_at' => null,
            ]);
        $preLinkedAccount->grantPermission(Permission::BrowseRoster);
        $preLinkedAccount->grantPermission(Permission::VerifyPayments);

        $this->post('/login', [
            'email' => 'marco.prelinked@synthetic.acms.test',
            'password' => 'SyntheticPass!2026',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $provisioner = User::factory()->create(['member_id' => null]);
        $provisioner->grantPermission(Permission::ProvisionAccounts);

        $authorized = app(AuthorizeMemberAccountActivation::class)->execute(
            actor: $provisioner,
            member: $member,
            targetEmail: 'marco.verified.officer@synthetic.acms.test',
            channelOwnership: AccountContactChannelOwnership::VerifiedMemberOwned,
            evidenceReference: 'SYN-VERIFY-DUAL-01',
        );

        $this->post('/activate-account', [
            'token' => $authorized->rawToken,
            'password' => 'DualRoleOfficerPass!2026',
            'password_confirmation' => 'DualRoleOfficerPass!2026',
        ])->assertRedirect('/staff/members');

        $preLinkedAccount->refresh();
        $this->assertAuthenticatedAs($preLinkedAccount);
        $this->assertSame('marco.verified.officer@synthetic.acms.test', $preLinkedAccount->email);
        $this->assertTrue($preLinkedAccount->isActivated());
        $this->assertTrue($preLinkedAccount->hasPermission(Permission::BrowseRoster));
        $this->assertTrue($preLinkedAccount->hasPermission(Permission::VerifyPayments));
        $this->assertSame(1, User::query()->where('member_id', $member->id)->count());
        $this->assertSame('marco.contact@synthetic.acms.test', $member->fresh()?->contact_email);
    }

    public function test_redemption_rejects_expired_wrong_purpose_revoked_changed_shared_and_unverified_bindings_with_zero_writes(): void
    {
        $provisioner = User::factory()->create(['member_id' => null]);
        $provisioner->grantPermission(Permission::ProvisionAccounts);
        $initialUserCount = User::query()->count();

        $expiredMember = Member::factory()->create();
        $expiredRawToken = bin2hex(random_bytes(32));
        $expiredDecision = AccountVerificationDecision::factory()
            ->forMember($expiredMember)
            ->decidedBy($provisioner)
            ->expired()
            ->create(['target_email' => 'expired.member@synthetic.acms.test']);
        AccountHandoffToken::factory()->forDecision($expiredDecision, $expiredRawToken)->create();

        $this->get("/activate-account/{$expiredRawToken}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/activate-account')
                ->where('tokenValid', false)
                ->where('verifiedEmail', null)
            );

        $this->post('/activate-account', [
            'token' => $expiredRawToken,
            'password' => 'ValidSecretPass!2026',
            'password_confirmation' => 'ValidSecretPass!2026',
        ])->assertSessionHasErrors('token');

        $recoveryMember = Member::factory()->create();
        $recoveryRawToken = bin2hex(random_bytes(32));
        $recoveryDecision = AccountVerificationDecision::factory()
            ->forMember($recoveryMember)
            ->decidedBy($provisioner)
            ->forPurpose(AccountVerificationPurpose::AccountRecovery)
            ->create(['target_email' => 'recovery.only@synthetic.acms.test']);
        AccountHandoffToken::factory()->forDecision($recoveryDecision, $recoveryRawToken)->create();

        $this->post('/activate-account', [
            'token' => $recoveryRawToken,
            'password' => 'ValidSecretPass!2026',
            'password_confirmation' => 'ValidSecretPass!2026',
        ])->assertSessionHasErrors('token');

        $revokedMember = Member::factory()->create();
        $revokedRawToken = bin2hex(random_bytes(32));
        $revokedDecision = AccountVerificationDecision::factory()
            ->forMember($revokedMember)
            ->decidedBy($provisioner)
            ->revoked($provisioner)
            ->create(['target_email' => 'revoked.member@synthetic.acms.test']);
        AccountHandoffToken::factory()->forDecision($revokedDecision, $revokedRawToken)->create([
            'revoked_at' => CarbonImmutable::now('UTC'),
        ]);

        $this->post('/activate-account', [
            'token' => $revokedRawToken,
            'password' => 'ValidSecretPass!2026',
            'password_confirmation' => 'ValidSecretPass!2026',
        ])->assertSessionHasErrors('token');

        $changedMember = Member::factory()->create();
        $changedRawToken = bin2hex(random_bytes(32));
        $changedDecision = AccountVerificationDecision::factory()
            ->forMember($changedMember)
            ->decidedBy($provisioner)
            ->create(['target_email' => 'changed.after.issue@synthetic.acms.test']);
        AccountHandoffToken::factory()->forDecision($changedDecision, $changedRawToken)->create([
            'target_email' => 'original.at.issue@synthetic.acms.test',
        ]);

        $this->post('/activate-account', [
            'token' => $changedRawToken,
            'password' => 'ValidSecretPass!2026',
            'password_confirmation' => 'ValidSecretPass!2026',
        ])->assertSessionHasErrors('token');

        $sharedLaterMember = Member::factory()->create();
        $sharedLaterResult = app(AuthorizeMemberAccountActivation::class)->execute(
            actor: $provisioner,
            member: $sharedLaterMember,
            targetEmail: 'became.shared@synthetic.acms.test',
            channelOwnership: AccountContactChannelOwnership::VerifiedMemberOwned,
            evidenceReference: 'SYN-VERIFY-SHARED-LATER',
        );
        Member::factory()->create([
            'contact_email' => 'became.shared@synthetic.acms.test',
        ]);

        $this->post('/activate-account', [
            'token' => $sharedLaterResult->rawToken,
            'password' => 'ValidSecretPass!2026',
            'password_confirmation' => 'ValidSecretPass!2026',
        ])->assertSessionHasErrors('token');

        $deniedChannelMember = Member::factory()->create();
        $deniedRawToken = bin2hex(random_bytes(32));
        $deniedDecisionId = DB::table('account_verification_decisions')->insertGetId([
            'member_id' => $deniedChannelMember->id,
            'actor_user_id' => $provisioner->id,
            'purpose' => AccountVerificationPurpose::AccountActivation->value,
            'permitted_use' => 'single_password_setup',
            'target_email' => 'secretary.managed@synthetic.acms.test',
            'channel_ownership' => AccountContactChannelOwnership::ThirdPartyManaged->value,
            'status' => AccountVerificationDecisionStatus::Denied->value,
            'evidence_reference' => 'SYN-VERIFY-SECRETARY',
            'is_synthetic' => true,
            'max_uses' => 1,
            'uses_count' => 0,
            'decided_at' => now()->utc(),
            'expires_at' => now()->utc()->addHour(),
            'created_at' => now()->utc(),
            'updated_at' => now()->utc(),
        ]);
        AccountHandoffToken::factory()->create([
            'verification_decision_id' => $deniedDecisionId,
            'member_id' => $deniedChannelMember->id,
            'purpose' => AccountVerificationPurpose::AccountActivation,
            'target_email' => 'secretary.managed@synthetic.acms.test',
            'token_hash' => AccountHandoffToken::hashRawToken($deniedRawToken),
        ]);

        $this->post('/activate-account', [
            'token' => $deniedRawToken,
            'password' => 'ValidSecretPass!2026',
            'password_confirmation' => 'ValidSecretPass!2026',
        ])->assertSessionHasErrors('token');

        $this->post('/activate-account', [
            'token' => 'nonexistent-random-token-value',
            'password' => 'ValidSecretPass!2026',
            'password_confirmation' => 'ValidSecretPass!2026',
        ])->assertSessionHasErrors('token');

        $this->assertGuest();
        $this->assertSame($initialUserCount, User::query()->count());
        $this->assertSame(0, AccountHandoffToken::query()->whereNotNull('redeemed_at')->count());
        $this->assertSame(
            0,
            AccountVerificationDecision::query()
                ->where('status', AccountVerificationDecisionStatus::Consumed->value)
                ->count(),
        );
    }

    public function test_redemption_rejects_pma_or_prc_derived_password_without_consuming_token_and_blocks_synthetic_decisions_in_production(): void
    {
        $member = Member::factory()->create([
            'pma_number' => 'PMA-2026-884422',
            'prc_number' => '008844221100',
        ]);
        $provisioner = User::factory()->create(['member_id' => null]);
        $provisioner->grantPermission(Permission::ProvisionAccounts);

        $authorized = app(AuthorizeMemberAccountActivation::class)->execute(
            actor: $provisioner,
            member: $member,
            targetEmail: 'independent.password@synthetic.acms.test',
            channelOwnership: AccountContactChannelOwnership::VerifiedMemberOwned,
            evidenceReference: 'SYN-VERIFY-PWD-CHECK',
        );

        $this->post('/activate-account', [
            'token' => $authorized->rawToken,
            'password' => 'PMA-2026-884422',
            'password_confirmation' => 'PMA-2026-884422',
        ])->assertSessionHasErrors('password');

        $this->post('/activate-account', [
            'token' => $authorized->rawToken,
            'password' => '008844221100',
            'password_confirmation' => '008844221100',
        ])->assertSessionHasErrors('password');

        $this->assertNull($authorized->handoffToken->fresh()?->redeemed_at);
        $this->assertSame(AccountVerificationDecisionStatus::Approved, $authorized->decision->fresh()?->status);
        $this->assertNull($member->fresh()?->signInAccount);

        $this->app->detectEnvironment(static fn (): string => 'production');
        config()->set('app.env', 'production');

        $this->withSession(['_token' => 'prod-redeem-csrf'])
            ->post('/activate-account', [
                '_token' => 'prod-redeem-csrf',
                'token' => $authorized->rawToken,
                'password' => 'FreshValidPassword!2026',
                'password_confirmation' => 'FreshValidPassword!2026',
            ])
            ->assertSessionHasErrors('token');

        $this->assertGuest();
        $this->assertNull($authorized->handoffToken->fresh()?->redeemed_at);
        $this->assertNull($member->fresh()?->signInAccount);
    }
}
