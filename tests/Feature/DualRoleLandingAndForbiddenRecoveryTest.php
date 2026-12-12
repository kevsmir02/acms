<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DualRoleLandingAndForbiddenRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_dual_role_accounts_land_staff_first_by_precedence_while_member_only_lands_on_profile(): void
    {
        $rosterMember = Member::factory()->create();
        $dualRoleRoster = User::factory()->forMember($rosterMember)->create([
            'email' => 'dual.roster@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ]);
        $dualRoleRoster->grantPermission(Permission::BrowseRoster);
        $dualRoleRoster->grantPermission(Permission::VerifyPayments);

        $this->assertTrue($dualRoleRoster->hasAnyStaffPermission());
        $this->assertSame('staff.members.index', $dualRoleRoster->permittedHomeRouteName());

        $this->post('/login', [
            'email' => 'dual.roster@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ])->assertRedirect('/staff/members');

        $this->actingAs($dualRoleRoster)
            ->get('/')
            ->assertRedirect('/staff/members');

        $this->post('/logout')->assertRedirect('/login');

        $verifierMember = Member::factory()->create();
        $dualRoleVerifier = User::factory()->forMember($verifierMember)->create([
            'email' => 'dual.verifier@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ]);
        $dualRoleVerifier->grantPermission(Permission::VerifyPayments);
        $dualRoleVerifier->grantPermission(Permission::ViewFinancialReports);

        $this->assertTrue($dualRoleVerifier->hasAnyStaffPermission());
        $this->assertSame('staff.finance.verifications.index', $dualRoleVerifier->permittedHomeRouteName());

        $this->post('/login', [
            'email' => 'dual.verifier@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ])->assertRedirect('/staff/finance/verifications');

        $this->actingAs($dualRoleVerifier)
            ->get('/')
            ->assertRedirect('/staff/finance/verifications');

        $this->post('/logout')->assertRedirect('/login');

        $enrollerMember = Member::factory()->create();
        $dualRoleEnroller = User::factory()->forMember($enrollerMember)->create([
            'email' => 'dual.enroller@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ]);
        $dualRoleEnroller->grantPermission(Permission::ManageMembers);

        $this->assertTrue($dualRoleEnroller->hasAnyStaffPermission());
        $this->assertSame('staff.members.create', $dualRoleEnroller->permittedHomeRouteName());

        $this->post('/login', [
            'email' => 'dual.enroller@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ])->assertRedirect('/staff/members/create');

        $this->actingAs($dualRoleEnroller)
            ->get('/')
            ->assertRedirect('/staff/members/create');

        $this->post('/logout')->assertRedirect('/login');

        $memberOnlyRecord = Member::factory()->create();
        $memberOnly = User::factory()->forMember($memberOnlyRecord)->create([
            'email' => 'member.only@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ]);

        $this->assertFalse($memberOnly->hasAnyStaffPermission());
        $this->assertSame('member.profile.show', $memberOnly->permittedHomeRouteName());

        $this->post('/login', [
            'email' => 'member.only@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ])->assertRedirect('/profile');

        $this->actingAs($memberOnly)
            ->get('/')
            ->assertRedirect('/profile');

        $this->post('/logout')->assertRedirect('/login');

        $unlinkedZeroPermission = User::factory()->create([
            'email' => 'unlinked.zero@synthetic.acms.test',
            'member_id' => null,
        ]);

        $this->assertFalse($unlinkedZeroPermission->hasAnyStaffPermission());
        $this->assertNull($unlinkedZeroPermission->permittedHomeRouteName());
        $this->assertSame('member.profile.show', $unlinkedZeroPermission->defaultHomeRouteName());

        $provisionOnlyMember = User::factory()->forMember(Member::factory()->create())->create([
            'email' => 'provision.only.member@synthetic.acms.test',
        ]);
        $provisionOnlyMember->grantPermission(Permission::ProvisionAccounts);

        $this->assertTrue($provisionOnlyMember->hasAnyStaffPermission());
        $this->assertSame('member.profile.show', $provisionOnlyMember->permittedHomeRouteName());

        $pmaViewerMember = User::factory()->forMember(Member::factory()->create())->create([
            'email' => 'dual.pma.viewer@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ]);
        $pmaViewerMember->grantPermission(Permission::ViewPmaRemittanceFilings);

        $this->assertTrue($pmaViewerMember->hasAnyStaffPermission());
        $this->assertSame('staff.pma.remittance-filings.index', $pmaViewerMember->permittedHomeRouteName());
        $this->assertSame('PMA Filings', $pmaViewerMember->permittedHomeLabel());

        $this->post('/login', [
            'email' => 'dual.pma.viewer@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ])->assertRedirect('/staff/pma/remittance-filings');

        $this->actingAs($pmaViewerMember)
            ->get('/staff/members')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('errors/forbidden')
                ->where('homeUrl', '/staff/pma/remittance-filings')
                ->where('homeLabel', 'Return to PMA Filings')
            );

        $this->post('/logout')->assertRedirect('/login');

        $pmaRecorderMember = User::factory()->forMember(Member::factory()->create())->create([
            'email' => 'dual.pma.recorder@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ]);
        $pmaRecorderMember->grantPermission(Permission::RecordPmaRemittanceFilings);

        $this->assertTrue($pmaRecorderMember->hasAnyStaffPermission());
        $this->assertSame('staff.pma.remittance-filings.create', $pmaRecorderMember->permittedHomeRouteName());
        $this->assertSame('Record PMA Filing', $pmaRecorderMember->permittedHomeLabel());

        $this->post('/login', [
            'email' => 'dual.pma.recorder@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ])->assertRedirect('/staff/pma/remittance-filings/create');

        $this->actingAs($pmaRecorderMember)
            ->get('/staff/pma/remittance-filings')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('errors/forbidden')
                ->where('homeUrl', '/staff/pma/remittance-filings/create')
                ->where('homeLabel', 'Return to Record PMA Filing')
            );
    }

    public function test_web_and_inertia_403_responses_render_branded_recovery_page_without_leaking_data_while_json_stays_json(): void
    {
        $secretMember = Member::factory()->create([
            'pma_number' => 'PMA-PRIVATE-403',
            'contact_email' => 'private.403@synthetic.acms.test',
        ]);

        $memberUser = User::factory()->forMember($secretMember)->create([
            'email' => 'member.403@synthetic.acms.test',
        ]);

        $memberWebDenied = $this->actingAs($memberUser)->get('/staff/members');
        $memberWebDenied
            ->assertForbidden()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('errors/forbidden')
                ->where('auth.account.email', 'member.403@synthetic.acms.test')
                ->where('accountEmail', 'member.403@synthetic.acms.test')
                ->where('homeUrl', '/profile')
                ->where('homeLabel', 'Return to My Profile')
            );
        $memberWebDenied->assertDontSee('PMA-PRIVATE-403');
        $memberWebDenied->assertDontSee('private.403@synthetic.acms.test');

        $memberInertiaDenied = $this->actingAs($memberUser)
            ->get('/staff/members', $this->inertiaHeaders('/staff/members'));
        $memberInertiaDenied
            ->assertForbidden()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'errors/forbidden')
            ->assertJsonPath('props.accountEmail', 'member.403@synthetic.acms.test')
            ->assertJsonPath('props.homeUrl', '/profile')
            ->assertJsonPath('props.homeLabel', 'Return to My Profile');

        $verifier = User::factory()->create([
            'email' => 'verifier.403@synthetic.acms.test',
            'member_id' => null,
        ]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $staffWebDenied = $this->actingAs($verifier)->get('/staff/members');
        $staffWebDenied
            ->assertForbidden()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('errors/forbidden')
                ->where('auth.account.email', 'verifier.403@synthetic.acms.test')
                ->where('accountEmail', 'verifier.403@synthetic.acms.test')
                ->where('homeUrl', '/staff/finance/verifications')
                ->where('homeLabel', 'Return to Payment Verification')
            );

        $unlinkedZeroPermission = User::factory()->create([
            'email' => 'outsider.403@synthetic.acms.test',
            'member_id' => null,
        ]);

        $unlinkedDenied = $this->actingAs($unlinkedZeroPermission)->get('/profile');
        $unlinkedDenied
            ->assertForbidden()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('errors/forbidden')
                ->where('auth.account.email', 'outsider.403@synthetic.acms.test')
                ->where('accountEmail', 'outsider.403@synthetic.acms.test')
                ->where('homeUrl', null)
                ->where('homeLabel', null)
            );
        $unlinkedDenied->assertDontSee('PMA-PRIVATE-403');

        $unlinkedInertiaDenied = $this->actingAs($unlinkedZeroPermission)
            ->post('/staff/members', [], $this->inertiaHeaders('/staff/members'));
        $unlinkedInertiaDenied
            ->assertForbidden()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'errors/forbidden')
            ->assertJsonPath('props.accountEmail', 'outsider.403@synthetic.acms.test')
            ->assertJsonPath('props.homeUrl', null)
            ->assertJsonPath('props.homeLabel', null);

        $this->actingAs($unlinkedZeroPermission)
            ->post('/logout')
            ->assertRedirect('/login');
        $this->assertGuest();

        $jsonDenied = $this->actingAs($memberUser)->getJson('/staff/members');
        $jsonDenied
            ->assertForbidden()
            ->assertJsonStructure(['message']);
        $this->assertFalse($jsonDenied->headers->has('X-Inertia'));
    }

    /**
     * @return array<string, string>
     */
    private function inertiaHeaders(string $path): array
    {
        $headers = ['X-Inertia' => 'true'];
        $version = app(HandleInertiaRequests::class)->version(Request::create($path));

        if ($version !== null) {
            $headers['X-Inertia-Version'] = $version;
        }

        return $headers;
    }
}
