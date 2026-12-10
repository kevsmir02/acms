<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\LegacyIdentityCandidate;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MemberProfileViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_anonymous_request_to_profile_redirects_to_login_without_leaking_member_data(): void
    {
        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-PRIVATE-901',
            'prc_number' => '0099901',
            'contact_email' => 'elena.private@synthetic.acms.test',
        ]);

        $response = $this->get('/profile');

        $response->assertRedirect('/login');
        $response->assertDontSee($member->pma_number);
        $response->assertDontSee($member->prc_number);
        $response->assertDontSee($member->contact_email);
    }

    public function test_authenticated_member_views_own_profile_with_minimal_shared_props_and_no_peer_data(): void
    {
        $member = Member::factory()
            ->withHistoricalProvenance(
                'synthetic-legacy-2026-12',
                'legacy_members',
                'syn-profile-1',
                'Life Member - Past President',
            )
            ->create([
                'first_name' => 'Elena',
                'middle_name' => 'Cruz',
                'last_name' => 'Santos',
                'pma_number' => 'PMA-1001',
                'prc_number' => '0011001',
                'contact_email' => 'elena.contact@synthetic.acms.test',
                'phone' => '+63 917 555 0101',
                'mailing_address' => '101 Medical Row, Angeles City',
                'birth_date' => '1978-04-12',
                'field_of_practice' => 'Internal Medicine',
                'licence_expiry_date' => '2028-04-12',
                'designations' => ['Past President'],
            ]);

        $peerMember = Member::factory()->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
            'pma_number' => 'PMA-PEER-2002',
            'prc_number' => '0022002',
            'contact_email' => 'marco.peer@synthetic.acms.test',
            'phone' => '+63 918 555 9999',
        ]);

        $user = User::factory()->forMember($member)->create([
            'email' => 'elena.signin@synthetic.acms.test',
        ]);

        $response = $this->actingAs($user)->get('/profile');

        $response
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/profile')
                ->where('auth.account.id', (string) $user->id)
                ->where('auth.account.email', 'elena.signin@synthetic.acms.test')
                ->where('auth.account.hasMemberProfile', true)
                ->where('auth.account.canBrowseRoster', false)
                ->missing('auth.account.password')
                ->missing('auth.account.remember_token')
                ->where('member.id', (string) $member->id)
                ->where('member.firstName', 'Elena')
                ->where('member.middleName', 'Cruz')
                ->where('member.lastName', 'Santos')
                ->where('member.fullName', 'Elena Cruz Santos')
                ->where('member.pmaNumber', 'PMA-1001')
                ->where('member.prcNumber', '0011001')
                ->where('member.contactEmail', 'elena.contact@synthetic.acms.test')
                ->where('member.phone', '+63 917 555 0101')
                ->where('member.mailingAddress', '101 Medical Row, Angeles City')
                ->where('member.birthDate', '1978-04-12')
                ->where('member.fieldOfPractice', 'Internal Medicine')
                ->where('member.licenceExpiryDate', '2028-04-12')
                ->where('member.membershipClassification', 'Life Member - Past President')
                ->where('member.historicalClassification', 'Life Member - Past President')
                ->where('member.designations', ['Past President'])
            );

        $response->assertDontSee($peerMember->pma_number);
        $response->assertDontSee($peerMember->prc_number);
        $response->assertDontSee($peerMember->contact_email);
        $response->assertDontSee($peerMember->phone);
        $response->assertDontSee($user->getRawOriginal('password'));
    }

    public function test_unlinked_outsider_and_unlinked_staff_operator_are_denied_profile_access(): void
    {
        $member = Member::factory()->create([
            'pma_number' => 'PMA-SECRET-777',
            'contact_email' => 'secret.member@synthetic.acms.test',
        ]);

        $outsider = User::factory()->create([
            'email' => 'outsider@synthetic.acms.test',
            'member_id' => null,
        ]);

        $outsiderResponse = $this->actingAs($outsider)->get('/profile');
        $outsiderResponse->assertForbidden();
        $outsiderResponse->assertDontSee($member->pma_number);
        $outsiderResponse->assertDontSee($member->contact_email);

        $staffOperator = User::factory()->create([
            'email' => 'staff@synthetic.acms.test',
            'member_id' => null,
        ]);
        $staffOperator->grantPermission(Permission::BrowseRoster);

        $staffResponse = $this->actingAs($staffOperator)->get('/profile');
        $staffResponse->assertForbidden();
        $staffResponse->assertDontSee($member->pma_number);
        $staffResponse->assertDontSee($member->contact_email);
    }

    public function test_profile_lookup_uses_explicit_account_link_not_matching_numeric_ids(): void
    {
        DB::statement("SELECT setval(pg_get_serial_sequence('members', 'id'), 500, false)");
        DB::statement("SELECT setval(pg_get_serial_sequence('users', 'id'), 500, false)");

        $decoyMember = Member::factory()->create([
            'first_name' => 'Decoy',
            'last_name' => 'Record',
            'pma_number' => 'PMA-DECOY-500',
        ]);

        $targetMember = Member::factory()->create([
            'first_name' => 'Target',
            'last_name' => 'Member',
            'pma_number' => 'PMA-TARGET-501',
        ]);

        $user = User::factory()->forMember($targetMember)->create([
            'email' => 'linked.target@synthetic.acms.test',
        ]);

        $this->assertSame($decoyMember->id, $user->id);
        $this->assertNotSame($targetMember->id, $user->id);

        $response = $this->actingAs($user)->get('/profile');

        $response
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/profile')
                ->where('member.id', (string) $targetMember->id)
                ->where('member.pmaNumber', 'PMA-TARGET-501')
            );

        $response->assertDontSee('PMA-DECOY-500');
    }

    public function test_external_identifier_changes_and_account_link_replacement_preserve_member_identity_and_provenance(): void
    {
        $member = Member::factory()
            ->withHistoricalProvenance(
                'synthetic-legacy-2026-12',
                'legacy_members',
                'syn-continuity-42',
                'Regular Member - Past President',
            )
            ->create([
                'first_name' => 'Elena',
                'middle_name' => 'Cruz',
                'last_name' => 'Santos',
                'pma_number' => 'PMA-OLD-100',
                'prc_number' => '0010001',
                'designations' => ['Past President'],
            ]);

        $originalMemberId = $member->id;

        $ambiguousCandidate = LegacyIdentityCandidate::factory()->create([
            'legacy_source_dataset' => 'synthetic-legacy-2026-12',
            'legacy_source_collection' => 'legacy_members',
            'legacy_source_record_ref' => 'syn-ambiguous-42',
            'first_name' => 'Elena',
            'middle_name' => 'C.',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-NEW-999',
            'prc_number' => '0099999',
            'recorded_classification' => 'Regular Member',
            'resolved_member_id' => null,
        ]);

        $originalAccount = User::factory()->forMember($member)->create([
            'email' => 'original.account@synthetic.acms.test',
        ]);

        $member->update([
            'pma_number' => 'PMA-NEW-999',
            'prc_number' => '0099999',
        ]);

        $this->actingAs($originalAccount)
            ->get('/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/profile')
                ->where('member.id', (string) $originalMemberId)
                ->where('member.pmaNumber', 'PMA-NEW-999')
                ->where('member.prcNumber', '0099999')
                ->where('member.membershipClassification', 'Regular Member - Past President')
                ->where('member.historicalClassification', 'Regular Member - Past President')
            );

        $originalAccount->update(['member_id' => null]);

        $replacementAccount = User::factory()->forMember($member)->create([
            'email' => 'replacement.account@synthetic.acms.test',
        ]);

        $this->actingAs($originalAccount->fresh())
            ->get('/profile')
            ->assertForbidden()
            ->assertDontSee('PMA-NEW-999');

        $this->actingAs($replacementAccount)
            ->get('/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/profile')
                ->where('auth.account.id', (string) $replacementAccount->id)
                ->where('member.id', (string) $originalMemberId)
                ->where('member.pmaNumber', 'PMA-NEW-999')
                ->where('member.prcNumber', '0099999')
                ->where('member.membershipClassification', 'Regular Member - Past President')
                ->where('member.historicalClassification', 'Regular Member - Past President')
            );

        $member->refresh();
        $this->assertSame($originalMemberId, $member->id);
        $this->assertSame('Regular Member - Past President', $member->historical_classification);
        $this->assertSame('synthetic-legacy-2026-12', $member->legacy_source_dataset);
        $this->assertSame('legacy_members', $member->legacy_source_collection);
        $this->assertSame('syn-continuity-42', $member->legacy_source_record_ref);

        $ambiguousCandidate->refresh();
        $this->assertNull($ambiguousCandidate->resolved_member_id);
    }

    public function test_root_redirects_guests_to_login_and_authenticated_members_to_profile(): void
    {
        $this->get('/')->assertRedirect('/login');

        $member = Member::factory()->create();
        $user = User::factory()->forMember($member)->create();

        $this->actingAs($user)->get('/')->assertRedirect('/profile');
    }
}
