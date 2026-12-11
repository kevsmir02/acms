<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\LegacyIdentityCandidate;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffMemberRosterTest extends TestCase
{
    use RefreshDatabase;

    public function test_roster_denies_anonymous_ordinary_member_with_designations_and_outsider_without_leaking_member_data(): void
    {
        $protectedMember = Member::factory()->create([
            'first_name' => 'Elena',
            'middle_name' => 'Cruz',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-PRIVATE-101',
            'prc_number' => '0099101',
            'contact_email' => 'elena.private@synthetic.acms.test',
            'phone' => '+63 917 555 8888',
            'mailing_address' => '999 Confidential Street, Angeles City',
        ]);

        $guestResponse = $this->get('/staff/members');
        $guestResponse->assertRedirect('/login');
        $this->assertResponseExcludesProtectedData($guestResponse, $protectedMember);

        $pastPresidentMember = Member::factory()->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
            'membership_classification' => 'Life Member - Past President',
            'historical_classification' => 'Life Member - Past President',
            'designations' => ['Past President', 'Officer'],
        ]);
        $pastPresidentAccount = User::factory()->forMember($pastPresidentMember)->create();

        $memberResponse = $this->actingAs($pastPresidentAccount)->get('/staff/members');
        $memberResponse->assertForbidden();
        $this->assertResponseExcludesProtectedData($memberResponse, $protectedMember);

        $memberInertiaResponse = $this->actingAs($pastPresidentAccount)
            ->withHeaders($this->inertiaRequestHeaders('/staff/members'))
            ->get('/staff/members');
        $memberInertiaResponse->assertForbidden();
        $this->assertResponseExcludesProtectedData($memberInertiaResponse, $protectedMember);

        $emeritusMember = Member::factory()->create([
            'first_name' => 'Clara',
            'last_name' => 'Bautista',
            'membership_classification' => 'Emeritus Member',
            'designations' => ['Officer'],
        ]);
        $emeritusAccount = User::factory()->forMember($emeritusMember)->create();

        $emeritusResponse = $this->actingAs($emeritusAccount)->get('/staff/members');
        $emeritusResponse->assertForbidden();
        $this->assertResponseExcludesProtectedData($emeritusResponse, $protectedMember);

        $outsiderAccount = User::factory()->create([
            'member_id' => null,
        ]);

        $outsiderResponse = $this->actingAs($outsiderAccount)->get('/staff/members');
        $outsiderResponse->assertForbidden();
        $this->assertResponseExcludesProtectedData($outsiderResponse, $protectedMember);
    }

    public function test_authorized_operator_browses_name_ordered_roster_with_minimal_payload_and_no_unlinked_candidates(): void
    {
        $santosElena = Member::factory()
            ->withHistoricalProvenance(
                'synthetic-legacy-2026-12',
                'legacy_members',
                'syn-roster-1',
                'Life Member - Past President',
            )
            ->create([
                'first_name' => 'Elena',
                'middle_name' => 'Cruz',
                'last_name' => 'Santos',
                'pma_number' => 'PMA-SYN-3001',
                'prc_number' => '0093001',
                'contact_email' => 'elena.santos.private@synthetic.acms.test',
                'phone' => '+63 917 555 3001',
                'mailing_address' => '301 Secret Lane, Angeles City',
                'birth_date' => '1976-03-14',
                'field_of_practice' => 'Internal Medicine',
                'licence_expiry_date' => '2029-03-14',
                'designations' => ['Past President'],
            ]);

        $santosAnaMiddleB = Member::factory()->create([
            'first_name' => 'Ana',
            'middle_name' => 'Bautista',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SYN-3002',
            'prc_number' => '0093002',
            'contact_email' => 'ana.b.santos@synthetic.acms.test',
            'phone' => '+63 917 555 3002',
            'membership_classification' => 'Regular Member',
        ]);

        $santosAnaMiddleA = Member::factory()->create([
            'first_name' => 'Ana',
            'middle_name' => 'Alvarez',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SYN-3003',
            'prc_number' => '0093003',
            'contact_email' => 'ana.a.santos@synthetic.acms.test',
            'phone' => '+63 917 555 3003',
            'membership_classification' => 'Emeritus Member',
        ]);

        $reyesMarco = Member::factory()->create([
            'first_name' => 'Marco',
            'middle_name' => 'Dizon',
            'last_name' => 'Reyes',
            'pma_number' => 'PMA-SYN-3004',
            'prc_number' => '0093004',
            'contact_email' => 'marco.reyes.private@synthetic.acms.test',
            'phone' => '+63 918 555 3004',
            'membership_classification' => 'Regular Member',
        ]);

        $linkedAccount = User::factory()->forMember($santosElena)->create([
            'email' => 'elena.login.only@synthetic.acms.test',
        ]);

        $unlinkedCandidate = LegacyIdentityCandidate::factory()->create([
            'first_name' => 'Ambiguous',
            'last_name' => 'Aardvark',
            'pma_number' => 'PMA-CANDIDATE-999',
            'resolved_member_id' => null,
        ]);

        $staffOperator = User::factory()->create([
            'email' => 'operator.roster@synthetic.acms.test',
            'member_id' => null,
        ]);
        $staffOperator->grantPermission(Permission::BrowseRoster);

        $response = $this->actingAs($staffOperator)->get('/staff/members');

        $response
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/index')
                ->where('auth.account.id', (string) $staffOperator->id)
                ->where('auth.account.email', 'operator.roster@synthetic.acms.test')
                ->where('auth.account.hasMemberProfile', false)
                ->where('auth.account.canBrowseRoster', true)
                ->missing('auth.account.password')
                ->missing('auth.account.remember_token')
                ->has('members', 4)
                ->where('members.0', [
                    'id' => (string) $reyesMarco->id,
                    'firstName' => 'Marco',
                    'middleName' => 'Dizon',
                    'lastName' => 'Reyes',
                    'pmaNumber' => 'PMA-SYN-3004',
                    'membershipClassification' => 'Regular Member',
                ])
                ->missing('members.0.fullName')
                ->where('members.1', [
                    'id' => (string) $santosAnaMiddleA->id,
                    'firstName' => 'Ana',
                    'middleName' => 'Alvarez',
                    'lastName' => 'Santos',
                    'pmaNumber' => 'PMA-SYN-3003',
                    'membershipClassification' => 'Emeritus Member',
                ])
                ->where('members.2', [
                    'id' => (string) $santosAnaMiddleB->id,
                    'firstName' => 'Ana',
                    'middleName' => 'Bautista',
                    'lastName' => 'Santos',
                    'pmaNumber' => 'PMA-SYN-3002',
                    'membershipClassification' => 'Regular Member',
                ])
                ->where('members.3', [
                    'id' => (string) $santosElena->id,
                    'firstName' => 'Elena',
                    'middleName' => 'Cruz',
                    'lastName' => 'Santos',
                    'pmaNumber' => 'PMA-SYN-3001',
                    'membershipClassification' => 'Life Member - Past President',
                ])
            );

        $response->assertDontSee('elena.santos.private@synthetic.acms.test');
        $response->assertDontSee('+63 917 555 3001');
        $response->assertDontSee('301 Secret Lane, Angeles City');
        $response->assertDontSee('1976-03-14');
        $response->assertDontSee('2029-03-14');
        $response->assertDontSee('0093001');
        $response->assertDontSee('Internal Medicine');
        $response->assertDontSee('syn-roster-1');
        $response->assertDontSee('elena.login.only@synthetic.acms.test');
        $response->assertDontSee($linkedAccount->getRawOriginal('password'));
        $response->assertDontSee($unlinkedCandidate->pma_number);
        $response->assertDontSee('Aardvark');
    }

    public function test_authorized_operator_receives_empty_roster_state_when_no_members_exist(): void
    {
        $staffOperator = User::factory()->create([
            'email' => 'operator.empty@synthetic.acms.test',
            'member_id' => null,
        ]);
        $staffOperator->grantPermission(Permission::BrowseRoster);

        $this->actingAs($staffOperator)
            ->get('/staff/members')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/index')
                ->where('members', [])
            );
    }

    public function test_member_detail_denies_anonymous_ordinary_member_with_designations_and_outsider_without_leaking_data(): void
    {
        $targetMember = Member::factory()
            ->withHistoricalProvenance(
                'synthetic-legacy-2026-12',
                'legacy_members',
                'syn-detail-target',
                'Life Member - Past President',
            )
            ->create([
                'first_name' => 'Elena',
                'middle_name' => 'Cruz',
                'last_name' => 'Santos',
                'pma_number' => 'PMA-DETAIL-701',
                'prc_number' => '0097701',
                'contact_email' => 'elena.detail.private@synthetic.acms.test',
                'phone' => '+63 917 555 7701',
                'mailing_address' => '701 Private Ave, Angeles City',
                'designations' => ['Past President'],
            ]);

        $guestResponse = $this->get("/staff/members/{$targetMember->id}");
        $guestResponse->assertRedirect('/login');
        $this->assertResponseExcludesProtectedData($guestResponse, $targetMember);

        $ordinaryMember = Member::factory()->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
            'membership_classification' => 'Life Member - Past President',
            'historical_classification' => 'Life Member - Past President',
            'designations' => ['Past President', 'Officer'],
        ]);
        $ordinaryAccount = User::factory()->forMember($ordinaryMember)->create();

        $peerDetailResponse = $this->actingAs($ordinaryAccount)->get("/staff/members/{$targetMember->id}");
        $peerDetailResponse->assertForbidden();
        $this->assertResponseExcludesProtectedData($peerDetailResponse, $targetMember);

        $ownViaStaffRouteResponse = $this->actingAs($ordinaryAccount)->get("/staff/members/{$ordinaryMember->id}");
        $ownViaStaffRouteResponse->assertForbidden();

        $missingViaMemberResponse = $this->actingAs($ordinaryAccount)->get('/staff/members/99999999');
        $missingViaMemberResponse->assertForbidden();
        $this->assertResponseExcludesProtectedData($missingViaMemberResponse, $targetMember);

        $outsiderAccount = User::factory()->create(['member_id' => null]);

        $outsiderResponse = $this->actingAs($outsiderAccount)->get("/staff/members/{$targetMember->id}");
        $outsiderResponse->assertForbidden();
        $this->assertResponseExcludesProtectedData($outsiderResponse, $targetMember);

        $outsiderMissingResponse = $this->actingAs($outsiderAccount)->get('/staff/members/99999999');
        $outsiderMissingResponse->assertForbidden();
        $this->assertResponseExcludesProtectedData($outsiderMissingResponse, $targetMember);
    }

    public function test_authorized_operator_views_read_only_member_detail_with_historical_classification_and_minimal_payload(): void
    {
        $targetMember = Member::factory()
            ->withHistoricalProvenance(
                'synthetic-legacy-2026-12',
                'legacy_members',
                'syn-detail-1001',
                'Regular Member - Past President',
            )
            ->create([
                'first_name' => 'Elena',
                'middle_name' => 'Cruz',
                'last_name' => 'Santos',
                'pma_number' => 'PMA-SYN-4001',
                'prc_number' => '0094001',
                'contact_email' => 'elena.contact@synthetic.acms.test',
                'phone' => '+63 917 555 4001',
                'mailing_address' => '401 Medical Center, Angeles City',
                'birth_date' => '1978-04-12',
                'field_of_practice' => 'Internal Medicine',
                'licence_expiry_date' => '2028-04-12',
                'membership_classification' => 'Life Member',
                'historical_classification' => 'Regular Member - Past President',
                'designations' => ['Past President', 'Officer'],
            ]);

        $linkedAccount = User::factory()->forMember($targetMember)->create([
            'email' => 'elena.signin.only@synthetic.acms.test',
        ]);

        $peerMember = Member::factory()->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
            'pma_number' => 'PMA-PEER-9999',
            'prc_number' => '0099999',
            'contact_email' => 'marco.peer.secret@synthetic.acms.test',
            'phone' => '+63 918 555 9999',
            'mailing_address' => '999 Peer Residence, Angeles City',
        ]);

        $newEnrolmentMember = Member::factory()->create([
            'first_name' => 'Liza',
            'middle_name' => null,
            'last_name' => 'Villanueva',
            'pma_number' => 'PMA-SYN-4002',
            'prc_number' => '0094002',
            'contact_email' => 'liza.contact@synthetic.acms.test',
            'phone' => null,
            'mailing_address' => null,
            'birth_date' => null,
            'field_of_practice' => 'Pediatrics',
            'licence_expiry_date' => null,
            'membership_classification' => 'Regular Member',
            'historical_classification' => null,
            'designations' => [],
        ]);

        $staffOperator = User::factory()->create([
            'email' => 'operator.detail@synthetic.acms.test',
            'member_id' => null,
        ]);
        $staffOperator->grantPermission(Permission::BrowseRoster);

        $detailResponse = $this->actingAs($staffOperator)->get("/staff/members/{$targetMember->id}");

        $detailResponse
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/show')
                ->where('auth.account.id', (string) $staffOperator->id)
                ->where('auth.account.canBrowseRoster', true)
                ->where('member', [
                    'id' => (string) $targetMember->id,
                    'firstName' => 'Elena',
                    'middleName' => 'Cruz',
                    'lastName' => 'Santos',
                    'fullName' => 'Elena Cruz Santos',
                    'pmaNumber' => 'PMA-SYN-4001',
                    'prcNumber' => '0094001',
                    'contactEmail' => 'elena.contact@synthetic.acms.test',
                    'phone' => '+63 917 555 4001',
                    'mailingAddress' => '401 Medical Center, Angeles City',
                    'birthDate' => '1978-04-12',
                    'fieldOfPractice' => 'Internal Medicine',
                    'licenceExpiryDate' => '2028-04-12',
                    'membershipClassification' => 'Life Member',
                    'historicalClassification' => 'Regular Member - Past President',
                    'designations' => ['Past President', 'Officer'],
                    'standing' => 'active',
                ])
                ->where('accountProvisioning', null)
                ->missing('member.signInAccount')
                ->missing('member.email')
                ->missing('member.password')
                ->missing('member.canEdit')
                ->missing('members')
            );

        $detailResponse->assertDontSee('elena.signin.only@synthetic.acms.test');
        $detailResponse->assertDontSee($linkedAccount->getRawOriginal('password'));
        $detailResponse->assertDontSee('syn-detail-1001');
        $this->assertResponseExcludesProtectedData($detailResponse, $peerMember);

        $newEnrolmentResponse = $this->actingAs($staffOperator)->get("/staff/members/{$newEnrolmentMember->id}");

        $newEnrolmentResponse
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/show')
                ->where('member.id', (string) $newEnrolmentMember->id)
                ->where('member.membershipClassification', 'Regular Member')
                ->where('member.historicalClassification', null)
                ->where('member.designations', [])
            );

        $notFoundResponse = $this->actingAs($staffOperator)->get('/staff/members/99999999');
        $notFoundResponse->assertNotFound();
        $this->assertResponseExcludesProtectedData($notFoundResponse, $targetMember);
        $this->assertResponseExcludesProtectedData($notFoundResponse, $peerMember);

        $malformedIdResponse = $this->actingAs($staffOperator)->get('/staff/members/not-a-numeric-id');
        $malformedIdResponse->assertNotFound();
        $this->assertResponseExcludesProtectedData($malformedIdResponse, $targetMember);

        $this->actingAs($staffOperator)
            ->patch("/staff/members/{$targetMember->id}", ['contact_email' => 'changed@synthetic.acms.test'])
            ->assertForbidden();
        $this->actingAs($staffOperator)
            ->put("/staff/members/{$targetMember->id}", ['contact_email' => 'changed@synthetic.acms.test'])
            ->assertStatus(405);
        $this->actingAs($staffOperator)
            ->delete("/staff/members/{$targetMember->id}")
            ->assertStatus(405);
    }

    public function test_staff_only_and_dual_role_operators_land_on_roster_after_login_and_home_while_member_only_lands_on_profile(): void
    {
        $staffOnlyOperator = User::factory()->create([
            'email' => 'staff.only@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
            'member_id' => null,
        ]);
        $staffOnlyOperator->grantPermission(Permission::BrowseRoster);

        $this->post('/login', [
            'email' => 'staff.only@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ])->assertRedirect('/staff/members');

        $this->actingAs($staffOnlyOperator)
            ->get('/')
            ->assertRedirect('/staff/members');

        $this->post('/logout')->assertRedirect('/login');

        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
        ]);
        $dualRoleUser = User::factory()->forMember($member)->create([
            'email' => 'dual.role@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ]);
        $dualRoleUser->grantPermission(Permission::BrowseRoster);

        $this->post('/login', [
            'email' => 'dual.role@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ])->assertRedirect('/staff/members');

        $this->actingAs($dualRoleUser)
            ->get('/')
            ->assertRedirect('/staff/members');

        $this->actingAs($dualRoleUser)
            ->get('/staff/members')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/index')
                ->where('auth.account.hasMemberProfile', true)
                ->where('auth.account.canBrowseRoster', true)
                ->has('members', 1)
            );

        $this->post('/logout')->assertRedirect('/login');

        $memberOnly = Member::factory()->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
        ]);
        $memberOnlyUser = User::factory()->forMember($memberOnly)->create([
            'email' => 'member.only@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ]);

        $this->post('/login', [
            'email' => 'member.only@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ])->assertRedirect('/profile');

        $this->actingAs($memberOnlyUser)
            ->get('/')
            ->assertRedirect('/profile');
    }

    private function assertResponseExcludesProtectedData(TestResponse $response, Member $member): void
    {
        $response->assertDontSee((string) $member->pma_number);
        $response->assertDontSee((string) $member->prc_number);
        $response->assertDontSee((string) $member->contact_email);
        $response->assertDontSee((string) $member->phone);
        $response->assertDontSee((string) $member->mailing_address);
        $response->assertDontSee($member->last_name);
    }

    private function inertiaRequestHeaders(string $path): array
    {
        $headers = ['X-Inertia' => 'true'];
        $version = app(HandleInertiaRequests::class)->version(Request::create($path));

        if ($version !== null) {
            $headers['X-Inertia-Version'] = $version;
        }

        return $headers;
    }
}
