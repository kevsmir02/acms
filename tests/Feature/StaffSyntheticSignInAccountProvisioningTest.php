<?php

namespace Tests\Feature;

use App\Enums\MemberAdminEventType;
use App\Enums\Permission;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffSyntheticSignInAccountProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_provisioning_denies_guests_members_outsiders_and_staff_without_accounts_provision(): void
    {
        $unlinkedMember = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
        ]);

        $this->post("/staff/members/{$unlinkedMember->id}/sign-in-account", [
            'email' => 'guest.blocked@synthetic.acms.test',
            'password' => 'FreshSyntheticPass!2026',
            'password_confirmation' => 'FreshSyntheticPass!2026',
        ])->assertRedirect('/login');

        $designatedMember = Member::factory()->create([
            'membership_classification' => 'Life Member - Past President',
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberAccount = User::factory()->forMember($designatedMember)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $rosterOnly = User::factory()->create(['member_id' => null]);
        $rosterOnly->grantPermission(Permission::BrowseRoster);

        $membersOnly = User::factory()->create(['member_id' => null]);
        $membersOnly->grantPermission(Permission::ManageMembers);

        $classificationsOnly = User::factory()->create(['member_id' => null]);
        $classificationsOnly->grantPermission(Permission::ManageClassifications);

        $initialUserCount = User::query()->count();

        foreach ([$memberAccount, $outsider, $rosterOnly, $membersOnly, $classificationsOnly] as $actor) {
            $this->actingAs($actor)
                ->post("/staff/members/{$unlinkedMember->id}/sign-in-account", [
                    'email' => 'blocked.provision@synthetic.acms.test',
                    'password' => 'FreshSyntheticPass!2026',
                    'password_confirmation' => 'FreshSyntheticPass!2026',
                ])
                ->assertForbidden();

            $this->actingAs($actor)
                ->post('/staff/members/99999999/sign-in-account', [
                    'email' => 'blocked.missing@synthetic.acms.test',
                    'password' => 'FreshSyntheticPass!2026',
                    'password_confirmation' => 'FreshSyntheticPass!2026',
                ])
                ->assertForbidden();
        }

        $this->assertSame($initialUserCount, User::query()->count());
        $this->assertNull($unlinkedMember->fresh()?->signInAccount);
        $this->assertSame(0, MemberAdminEvent::query()->count());
    }

    public function test_authorized_staff_links_framework_hashed_synthetic_account_preserving_independent_contact_email_and_hiding_passwords(): void
    {
        $unlinkedMember = Member::factory()->create([
            'first_name' => 'Liza',
            'last_name' => 'Villanueva',
            'pma_number' => 'PMA-SYN-8801',
            'prc_number' => '0098801',
            'contact_email' => 'liza.contact.original@synthetic.acms.test',
        ]);

        $provisioner = User::factory()->create([
            'email' => 'provisioner@synthetic.acms.test',
            'member_id' => null,
        ]);
        $provisioner->grantPermission(Permission::BrowseRoster);
        $provisioner->grantPermission(Permission::ManageMembers);
        $provisioner->grantPermission(Permission::ProvisionAccounts);

        $loggedMessages = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        $plainPassword = 'FreshSyntheticSecret!2026';

        $this->actingAs($provisioner)
            ->post("/staff/members/{$unlinkedMember->id}/sign-in-account", [
                'email' => 'Liza.Login@Synthetic.ACMS.Test',
                'password' => $plainPassword,
                'password_confirmation' => $plainPassword,
            ])
            ->assertRedirect("/staff/members/{$unlinkedMember->id}")
            ->assertSessionHas('status', 'Synthetic Sign-in account has been linked to this member.');

        $linkedAccount = User::query()->where('member_id', $unlinkedMember->id)->firstOrFail();
        $this->assertSame('liza.login@synthetic.acms.test', $linkedAccount->email);
        $this->assertNotSame($plainPassword, $linkedAccount->getRawOriginal('password'));
        $this->assertTrue(Hash::check($plainPassword, $linkedAccount->password));
        $this->assertTrue($linkedAccount->isActivated());

        $unlinkedMember->refresh();
        $this->assertSame('liza.contact.original@synthetic.acms.test', $unlinkedMember->contact_email);

        $auditEvent = MemberAdminEvent::query()->where('member_id', $unlinkedMember->id)->firstOrFail();
        $this->assertSame($provisioner->id, $auditEvent->actor_user_id);
        $this->assertSame(MemberAdminEventType::SignInAccountLinked, $auditEvent->event_type);
        $this->assertSame(['sign_in_account'], $auditEvent->changed_fields);

        $serializedAudit = json_encode($auditEvent->toArray(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($plainPassword, $serializedAudit);
        $this->assertStringNotContainsString('liza.login@synthetic.acms.test', $serializedAudit);

        $combinedLogs = implode("\n", $loggedMessages);
        $this->assertStringNotContainsString($plainPassword, $combinedLogs);
        $this->assertStringNotContainsString('liza.login@synthetic.acms.test', $combinedLogs);
        $this->assertStringNotContainsString($linkedAccount->getRawOriginal('password'), $combinedLogs);

        $detailResponse = $this->actingAs($provisioner)->get("/staff/members/{$unlinkedMember->id}");
        $detailResponse
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/show')
                ->where('accountProvisioning.enabled', true)
                ->where('accountProvisioning.hasSignInAccount', true)
                ->missing('member.password')
                ->missing('accountProvisioning.password')
            );
        $detailResponse->assertDontSee($plainPassword);
        $detailResponse->assertDontSee($linkedAccount->getRawOriginal('password'));

        $editResponse = $this->actingAs($provisioner)->get("/staff/members/{$unlinkedMember->id}/edit");
        $editResponse->assertOk();
        $editResponse->assertDontSee($plainPassword);
        $editResponse->assertDontSee($linkedAccount->getRawOriginal('password'));

        $this->post('/logout');

        $this->post('/login', [
            'email' => 'liza.login@synthetic.acms.test',
            'password' => $plainPassword,
        ])->assertRedirect('/profile');
    }

    public function test_account_provisioning_rejects_prc_or_pma_derived_passwords_duplicate_email_and_already_linked_members(): void
    {
        $unlinkedMember = Member::factory()->create([
            'pma_number' => 'PMA-2026-991100',
            'prc_number' => '009911002233',
        ]);

        $existingAccount = User::factory()->create([
            'email' => 'existing.login@synthetic.acms.test',
            'member_id' => null,
        ]);

        $provisioner = User::factory()->create(['member_id' => null]);
        $provisioner->grantPermission(Permission::ProvisionAccounts);

        $this->actingAs($provisioner)
            ->post("/staff/members/{$unlinkedMember->id}/sign-in-account", [
                'email' => 'liza.pma.fail@synthetic.acms.test',
                'password' => 'PMA-2026-991100',
                'password_confirmation' => 'PMA-2026-991100',
            ])
            ->assertSessionHasErrors('password');

        $this->actingAs($provisioner)
            ->post("/staff/members/{$unlinkedMember->id}/sign-in-account", [
                'email' => 'liza.prc.fail@synthetic.acms.test',
                'password' => '009911002233',
                'password_confirmation' => '009911002233',
            ])
            ->assertSessionHasErrors('password');

        $this->actingAs($provisioner)
            ->post("/staff/members/{$unlinkedMember->id}/sign-in-account", [
                'email' => $existingAccount->email,
                'password' => 'IndependentSecret!2026',
                'password_confirmation' => 'IndependentSecret!2026',
            ])
            ->assertSessionHasErrors('email');

        $this->assertNull($unlinkedMember->fresh()?->signInAccount);

        User::factory()->forMember($unlinkedMember)->create([
            'email' => 'already.linked@synthetic.acms.test',
        ]);

        $this->actingAs($provisioner)
            ->post("/staff/members/{$unlinkedMember->id}/sign-in-account", [
                'email' => 'second.attempt@synthetic.acms.test',
                'password' => 'IndependentSecret!2026',
                'password_confirmation' => 'IndependentSecret!2026',
            ])
            ->assertSessionHasErrors('sign_in_account');

        $this->assertDatabaseMissing('users', ['email' => 'second.attempt@synthetic.acms.test']);
    }

    public function test_server_side_guard_refuses_account_provisioning_in_production_or_when_synthetic_config_is_disabled(): void
    {
        $unlinkedMember = Member::factory()->create();

        $provisioner = User::factory()->create(['member_id' => null]);
        $provisioner->grantPermission(Permission::ProvisionAccounts);

        $initialUserCount = User::query()->count();

        config()->set('acms.synthetic_fixtures.enabled', false);

        $this->actingAs($provisioner)
            ->post("/staff/members/{$unlinkedMember->id}/sign-in-account", [
                'email' => 'refused.disabled@synthetic.acms.test',
                'password' => 'FreshSyntheticSecret!2026',
                'password_confirmation' => 'FreshSyntheticSecret!2026',
                'synthetic' => true,
            ])
            ->assertForbidden();

        config()->set('acms.synthetic_fixtures.enabled', true);
        config()->set('acms.synthetic_fixtures.allowed_databases', ['some_other_approved_db']);

        $this->actingAs($provisioner)
            ->post("/staff/members/{$unlinkedMember->id}/sign-in-account", [
                'email' => 'refused.unapproved.db@synthetic.acms.test',
                'password' => 'FreshSyntheticSecret!2026',
                'password_confirmation' => 'FreshSyntheticSecret!2026',
                'synthetic' => true,
            ])
            ->assertForbidden();

        config()->set('acms.synthetic_fixtures.allowed_databases', [
            (string) config('database.connections.pgsql.database'),
        ]);
        $this->app->detectEnvironment(static fn (): string => 'production');
        config()->set('app.env', 'production');

        $this->actingAs($provisioner)
            ->withSession(['_token' => 'prod-sim-csrf-token'])
            ->post("/staff/members/{$unlinkedMember->id}/sign-in-account", [
                '_token' => 'prod-sim-csrf-token',
                'email' => 'refused.production@synthetic.acms.test',
                'password' => 'FreshSyntheticSecret!2026',
                'password_confirmation' => 'FreshSyntheticSecret!2026',
                'synthetic' => true,
            ])
            ->assertForbidden();

        $this->assertSame($initialUserCount, User::query()->count());
        $this->assertNull($unlinkedMember->fresh()?->signInAccount);
        $this->assertSame(0, MemberAdminEvent::query()->count());
    }
}
