<?php

namespace Tests\Feature;

use App\Actions\Accounts\AuthorizeMemberAccountActivation;
use App\Actions\Accounts\AuthorizeMemberAccountRecovery;
use App\Actions\Accounts\RevokeAccountVerificationDecision;
use App\Enums\AccountContactChannelOwnership;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationPurpose;
use App\Enums\MemberStanding;
use App\Enums\Permission;
use App\Models\AccountHandoffToken;
use App\Models\AccountVerificationDecision;
use App\Models\BalanceDefinition;
use App\Models\ConfirmedPayment;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccountRecoveryRedemptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_recovers_verified_account_invalidates_prior_sessions_preserves_identity_and_transactions_and_blocks_replay(): void
    {
        $member = Member::factory()
            ->withHistoricalProvenance(
                'synthetic-legacy-2026-12',
                'legacy_members',
                'syn-recovery-201',
                'Life Member - Past President',
            )
            ->create([
                'first_name' => 'Elena',
                'last_name' => 'Santos',
                'pma_number' => 'PMA-SYN-6201',
                'prc_number' => '0096201',
                'contact_email' => 'elena.profile.contact@synthetic.acms.test',
            ]);

        $oldPassword = 'OriginalMemberSecret!2026';
        $existingUser = User::factory()->forMember($member)->create([
            'email' => 'elena.verified.signin@synthetic.acms.test',
            'password' => $oldPassword,
            'remember_token' => 'prior-remember-token-6201',
        ]);

        $balanceDefinition = BalanceDefinition::factory()->create([
            'title' => 'Prior Dues Arrears',
        ]);
        $obligation = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
        ]);
        $submission = PaymentSubmission::factory()->confirmed()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $existingUser->id,
            'submitted_amount' => '2900.00',
        ]);
        $attempt = PaymentReviewAttempt::factory()->approved()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $existingUser->id,
            'submitted_amount' => '2900.00',
        ]);
        $confirmedPayment = ConfirmedPayment::factory()->create([
            'payment_submission_id' => $submission->id,
            'payment_review_attempt_id' => $attempt->id,
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
        ]);
        PaymentAllocation::query()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '2900.00',
        ]);

        $unrelatedMember = Member::factory()->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
            'contact_email' => 'marco.unrelated@synthetic.acms.test',
        ]);
        $unrelatedUser = User::factory()->forMember($unrelatedMember)->create([
            'email' => 'marco.unrelated.signin@synthetic.acms.test',
            'password' => 'UnrelatedMemberPass!2026',
        ]);
        $unrelatedObligation = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $unrelatedMember->id,
            'original_amount_owed' => '1500.00',
            'amount_owed' => '1500.00',
        ]);

        DB::table('sessions')->insert([
            [
                'id' => 'prior-active-session-elena-1',
                'user_id' => $existingUser->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'SyntheticBrowser/1.0',
                'payload' => base64_encode('synthetic-payload-1'),
                'last_activity' => time(),
            ],
            [
                'id' => 'prior-active-session-elena-2',
                'user_id' => $existingUser->id,
                'ip_address' => '127.0.0.2',
                'user_agent' => 'SyntheticMobile/1.0',
                'payload' => base64_encode('synthetic-payload-2'),
                'last_activity' => time(),
            ],
            [
                'id' => 'unrelated-active-session-marco',
                'user_id' => $unrelatedUser->id,
                'ip_address' => '127.0.0.3',
                'user_agent' => 'SyntheticBrowser/2.0',
                'payload' => base64_encode('synthetic-payload-3'),
                'last_activity' => time(),
            ],
        ]);

        $provisioner = User::factory()->create(['member_id' => null]);
        $provisioner->grantPermission(Permission::ProvisionAccounts);

        $authorized = app(AuthorizeMemberAccountRecovery::class)->execute(
            actor: $provisioner,
            member: $member,
            targetEmail: 'elena.verified.signin@synthetic.acms.test',
            channelOwnership: AccountContactChannelOwnership::VerifiedMemberOwned,
            evidenceReference: 'SYN-REC-2026-6201',
        );

        $showResponse = $this->get("/account-recovery/{$authorized->rawToken}");

        $showResponse
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/recover-account')
                ->where('tokenValid', true)
                ->where('verifiedEmail', 'elena.verified.signin@synthetic.acms.test')
                ->where('isSynthetic', true)
                ->missing('member')
            );
        $this->assertStringContainsString('no-store', (string) $showResponse->headers->get('Cache-Control'));
        $showResponse->assertDontSee('PMA-SYN-6201');
        $showResponse->assertDontSee('0096201');

        $loggedMessages = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        $newPassword = 'RecoveredElenaSecret!2026';

        $this->post('/account-recovery/reset', [
            'token' => $authorized->rawToken,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])
            ->assertRedirect('/login')
            ->assertSessionHas('status');

        $this->assertGuest();

        $recoveredUser = User::query()->findOrFail($existingUser->id);
        $this->assertSame($existingUser->id, $recoveredUser->id);
        $this->assertSame($member->id, $recoveredUser->member_id);
        $this->assertSame('elena.verified.signin@synthetic.acms.test', $recoveredUser->email);
        $this->assertTrue($recoveredUser->isActivated());
        $this->assertTrue(Hash::check($newPassword, $recoveredUser->password));
        $this->assertFalse(Hash::check($oldPassword, $recoveredUser->password));
        $this->assertNotSame('prior-remember-token-6201', $recoveredUser->remember_token);
        $this->assertSame(0, UserPermission::query()->where('user_id', $recoveredUser->id)->count());

        $this->assertSame(0, DB::table('sessions')->where('user_id', $recoveredUser->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('id', 'unrelated-active-session-marco')->count());

        $decision = $authorized->decision->fresh();
        $tokenRecord = $authorized->handoffToken->fresh();
        $this->assertSame(AccountVerificationDecisionStatus::Consumed, $decision?->status);
        $this->assertSame(1, $decision?->uses_count);
        $this->assertSame($recoveredUser->id, $decision?->consumed_by_user_id);
        $this->assertNotNull($decision?->consumed_at);
        $this->assertNotNull($tokenRecord?->redeemed_at);

        $member->refresh();
        $this->assertSame('elena.profile.contact@synthetic.acms.test', $member->contact_email);
        $this->assertSame('syn-recovery-201', $member->legacy_source_record_ref);
        $this->assertSame('Life Member - Past President', $member->historical_classification);
        $this->assertSame('2900.00', $obligation->fresh()?->amount_owed->toDecimalString());
        $this->assertSame('2900.00', $confirmedPayment->fresh()?->confirmed_amount->toDecimalString());

        $this->assertSame('marco.unrelated@synthetic.acms.test', $unrelatedMember->fresh()?->contact_email);
        $this->assertTrue(Hash::check('UnrelatedMemberPass!2026', $unrelatedUser->fresh()->password));
        $this->assertSame('1500.00', $unrelatedObligation->fresh()?->amount_owed->toDecimalString());

        $combinedLogs = implode("\n", $loggedMessages);
        $this->assertStringNotContainsString($authorized->rawToken, $combinedLogs);
        $this->assertStringNotContainsString($newPassword, $combinedLogs);
        $this->assertStringNotContainsString('elena.verified.signin@synthetic.acms.test', $combinedLogs);

        $this->post('/login', [
            'email' => 'elena.verified.signin@synthetic.acms.test',
            'password' => $oldPassword,
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', [
            'email' => 'elena.verified.signin@synthetic.acms.test',
            'password' => $newPassword,
        ])->assertRedirect('/profile');
        $this->assertAuthenticatedAs($recoveredUser);

        $this->get('/obligations')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/obligations')
                ->where('member.id', (string) $member->id)
                ->has('groups', 1)
                ->where('groups.0.obligations.0.id', (string) $obligation->id)
            );

        $this->post('/logout')->assertRedirect('/login');

        $this->post('/account-recovery/reset', [
            'token' => $authorized->rawToken,
            'password' => 'ReplayAttemptSecret!2026',
            'password_confirmation' => 'ReplayAttemptSecret!2026',
        ])->assertSessionHasErrors('token');

        $this->assertGuest();
        $this->assertTrue(Hash::check($newPassword, $recoveredUser->fresh()->password));
    }

    public function test_redemption_rejects_expired_revoked_activation_substitution_privileged_toctou_closed_and_changed_bindings_with_zero_writes(): void
    {
        $provisioner = User::factory()->create(['member_id' => null]);
        $provisioner->grantPermission(Permission::ProvisionAccounts);

        $expiredMember = Member::factory()->create();
        $expiredUser = User::factory()->forMember($expiredMember)->create([
            'email' => 'expired.recovery@synthetic.acms.test',
            'password' => 'ExpiredInitialSecret!2026',
        ]);
        $expiredRawToken = bin2hex(random_bytes(32));
        $expiredDecision = AccountVerificationDecision::factory()
            ->forMember($expiredMember)
            ->decidedBy($provisioner)
            ->forPurpose(AccountVerificationPurpose::AccountRecovery)
            ->expired()
            ->create(['target_email' => 'expired.recovery@synthetic.acms.test']);
        AccountHandoffToken::factory()->forDecision($expiredDecision, $expiredRawToken)->create();

        $this->get("/account-recovery/{$expiredRawToken}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/recover-account')
                ->where('tokenValid', false)
                ->where('verifiedEmail', null)
            );

        $this->post('/account-recovery/reset', [
            'token' => $expiredRawToken,
            'password' => 'ValidReplacementPass!2026',
            'password_confirmation' => 'ValidReplacementPass!2026',
        ])->assertSessionHasErrors('token');
        $this->assertTrue(Hash::check('ExpiredInitialSecret!2026', $expiredUser->fresh()->password));

        $activationMember = Member::factory()->create();
        $activationAuthorized = app(AuthorizeMemberAccountActivation::class)->execute(
            actor: $provisioner,
            member: $activationMember,
            targetEmail: 'activation.sub@synthetic.acms.test',
            channelOwnership: AccountContactChannelOwnership::VerifiedMemberOwned,
            evidenceReference: 'SYN-ACT-SUB-01',
        );

        $this->get("/account-recovery/{$activationAuthorized->rawToken}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/recover-account')
                ->where('tokenValid', false)
            );

        $this->post('/account-recovery/reset', [
            'token' => $activationAuthorized->rawToken,
            'password' => 'ValidReplacementPass!2026',
            'password_confirmation' => 'ValidReplacementPass!2026',
        ])->assertSessionHasErrors('token');
        $this->assertSame(AccountVerificationDecisionStatus::Approved, $activationAuthorized->decision->fresh()?->status);
        $this->assertNull($activationAuthorized->handoffToken->fresh()?->redeemed_at);

        $recoveryMember = Member::factory()->create();
        $recoveryUser = User::factory()->forMember($recoveryMember)->create([
            'email' => 'recovery.sub@synthetic.acms.test',
            'password' => 'RecoverySubInitial!2026',
        ]);
        $recoveryAuthorized = app(AuthorizeMemberAccountRecovery::class)->execute(
            actor: $provisioner,
            member: $recoveryMember,
            targetEmail: 'recovery.sub@synthetic.acms.test',
            channelOwnership: AccountContactChannelOwnership::VerifiedMemberOwned,
            evidenceReference: 'SYN-REC-SUB-01',
        );

        $this->get("/activate-account/{$recoveryAuthorized->rawToken}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/activate-account')
                ->where('tokenValid', false)
            );

        $this->post('/activate-account', [
            'token' => $recoveryAuthorized->rawToken,
            'password' => 'ValidReplacementPass!2026',
            'password_confirmation' => 'ValidReplacementPass!2026',
        ])->assertSessionHasErrors('token');
        $this->assertSame(AccountVerificationDecisionStatus::Approved, $recoveryAuthorized->decision->fresh()?->status);
        $this->assertTrue(Hash::check('RecoverySubInitial!2026', $recoveryUser->fresh()->password));

        app(RevokeAccountVerificationDecision::class)->execute(
            actor: $provisioner,
            member: $recoveryMember,
            decision: $recoveryAuthorized->decision,
            reason: 'Revoked before redemption',
            expectedPurpose: AccountVerificationPurpose::AccountRecovery,
        );

        $this->post('/account-recovery/reset', [
            'token' => $recoveryAuthorized->rawToken,
            'password' => 'ValidReplacementPass!2026',
            'password_confirmation' => 'ValidReplacementPass!2026',
        ])->assertSessionHasErrors('token');
        $this->assertTrue(Hash::check('RecoverySubInitial!2026', $recoveryUser->fresh()->password));

        $toctouMember = Member::factory()->create();
        $toctouUser = User::factory()->forMember($toctouMember)->create([
            'email' => 'toctou.privileged@synthetic.acms.test',
            'password' => 'ToctouInitialPass!2026',
        ]);
        $toctouAuthorized = app(AuthorizeMemberAccountRecovery::class)->execute(
            actor: $provisioner,
            member: $toctouMember,
            targetEmail: 'toctou.privileged@synthetic.acms.test',
            channelOwnership: AccountContactChannelOwnership::VerifiedMemberOwned,
            evidenceReference: 'SYN-REC-TOCTOU-PRIV',
        );
        $toctouUser->grantPermission(Permission::BrowseRoster);

        $this->get("/account-recovery/{$toctouAuthorized->rawToken}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/recover-account')
                ->where('tokenValid', false)
            );
        $this->post('/account-recovery/reset', [
            'token' => $toctouAuthorized->rawToken,
            'password' => 'ValidReplacementPass!2026',
            'password_confirmation' => 'ValidReplacementPass!2026',
        ])->assertSessionHasErrors('token');
        $this->assertTrue(Hash::check('ToctouInitialPass!2026', $toctouUser->fresh()->password));

        $closedLaterMember = Member::factory()->create();
        $closedLaterUser = User::factory()->forMember($closedLaterMember)->create([
            'email' => 'closed.later@synthetic.acms.test',
            'password' => 'ClosedLaterInitial!2026',
        ]);
        $closedLaterAuthorized = app(AuthorizeMemberAccountRecovery::class)->execute(
            actor: $provisioner,
            member: $closedLaterMember,
            targetEmail: 'closed.later@synthetic.acms.test',
            channelOwnership: AccountContactChannelOwnership::VerifiedMemberOwned,
            evidenceReference: 'SYN-REC-TOCTOU-CLOSED',
        );
        $closedLaterMember->update([
            'standing' => MemberStanding::Deceased,
            'closed_at' => now()->utc(),
            'closed_by_user_id' => $provisioner->id,
            'closure_reason' => 'Closed after issuance',
            'closure_approval_reference' => 'SYN-CLOSE-TOCTOU',
        ]);

        $this->post('/account-recovery/reset', [
            'token' => $closedLaterAuthorized->rawToken,
            'password' => 'ValidReplacementPass!2026',
            'password_confirmation' => 'ValidReplacementPass!2026',
        ])->assertSessionHasErrors('token');
        $this->assertTrue(Hash::check('ClosedLaterInitial!2026', $closedLaterUser->fresh()->password));

        $sharedLaterMember = Member::factory()->create();
        $sharedLaterUser = User::factory()->forMember($sharedLaterMember)->create([
            'email' => 'shared.later@synthetic.acms.test',
            'password' => 'SharedLaterInitial!2026',
        ]);
        $sharedLaterAuthorized = app(AuthorizeMemberAccountRecovery::class)->execute(
            actor: $provisioner,
            member: $sharedLaterMember,
            targetEmail: 'shared.later@synthetic.acms.test',
            channelOwnership: AccountContactChannelOwnership::VerifiedMemberOwned,
            evidenceReference: 'SYN-REC-TOCTOU-SHARED',
        );
        Member::factory()->create([
            'contact_email' => 'shared.later@synthetic.acms.test',
        ]);

        $this->post('/account-recovery/reset', [
            'token' => $sharedLaterAuthorized->rawToken,
            'password' => 'ValidReplacementPass!2026',
            'password_confirmation' => 'ValidReplacementPass!2026',
        ])->assertSessionHasErrors('token');
        $this->assertTrue(Hash::check('SharedLaterInitial!2026', $sharedLaterUser->fresh()->password));

        $synthMember = Member::factory()->create();
        $synthUser = User::factory()->forMember($synthMember)->create([
            'email' => 'synth.disabled@synthetic.acms.test',
            'password' => 'SynthDisabledInitial!2026',
        ]);
        $synthAuthorized = app(AuthorizeMemberAccountRecovery::class)->execute(
            actor: $provisioner,
            member: $synthMember,
            targetEmail: 'synth.disabled@synthetic.acms.test',
            channelOwnership: AccountContactChannelOwnership::VerifiedMemberOwned,
            evidenceReference: 'SYN-REC-SYNTH-GUARD',
        );

        config(['acms.synthetic_fixtures.enabled' => false]);

        $this->get("/account-recovery/{$synthAuthorized->rawToken}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/recover-account')
                ->where('tokenValid', false)
            );
        $this->post('/account-recovery/reset', [
            'token' => $synthAuthorized->rawToken,
            'password' => 'ValidReplacementPass!2026',
            'password_confirmation' => 'ValidReplacementPass!2026',
        ])->assertSessionHasErrors('token');
        $this->assertTrue(Hash::check('SynthDisabledInitial!2026', $synthUser->fresh()->password));
    }

    public function test_recovery_rejects_pma_or_prc_derived_passwords_without_consuming_token(): void
    {
        $provisioner = User::factory()->create(['member_id' => null]);
        $provisioner->grantPermission(Permission::ProvisionAccounts);

        $member = Member::factory()->create([
            'pma_number' => 'PMA-SYN-8844',
            'prc_number' => '0098844',
        ]);
        $user = User::factory()->forMember($member)->create([
            'email' => 'pma.check.recovery@synthetic.acms.test',
            'password' => 'BeforePmaCheck!2026',
        ]);

        $authorized = app(AuthorizeMemberAccountRecovery::class)->execute(
            actor: $provisioner,
            member: $member,
            targetEmail: 'pma.check.recovery@synthetic.acms.test',
            channelOwnership: AccountContactChannelOwnership::VerifiedMemberOwned,
            evidenceReference: 'SYN-REC-PMA-CHECK',
        );

        $this->post('/account-recovery/reset', [
            'token' => $authorized->rawToken,
            'password' => 'PMA-SYN-8844-extra',
            'password_confirmation' => 'PMA-SYN-8844-extra',
        ])->assertSessionHasErrors('password');

        $this->post('/account-recovery/reset', [
            'token' => $authorized->rawToken,
            'password' => 'Pass-0098844-secret',
            'password_confirmation' => 'Pass-0098844-secret',
        ])->assertSessionHasErrors('password');

        $this->assertSame(AccountVerificationDecisionStatus::Approved, $authorized->decision->fresh()?->status);
        $this->assertNull($authorized->handoffToken->fresh()?->redeemed_at);
        $this->assertTrue(Hash::check('BeforePmaCheck!2026', $user->fresh()->password));

        $this->post('/account-recovery/reset', [
            'token' => $authorized->rawToken,
            'password' => 'IndependentRecovered!2026',
            'password_confirmation' => 'IndependentRecovered!2026',
        ])->assertRedirect('/login');

        $this->assertSame(AccountVerificationDecisionStatus::Consumed, $authorized->decision->fresh()?->status);
        $this->assertTrue(Hash::check('IndependentRecovered!2026', $user->fresh()->password));
    }
}
