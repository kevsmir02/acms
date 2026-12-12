<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RolloutMembershipAndPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_member_detail_preserves_whitelisted_roster_return_query_and_strips_invalid_params(): void
    {
        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::BrowseRoster);

        $classification = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
        ]);
        $member = Member::factory()->create([
            'membership_classification_id' => $classification->id,
        ]);

        $this->actingAs($staff)
            ->get(route('staff.members.show', [
                'member' => $member,
                'search' => 'Santos',
                'classification' => $classification->id,
                'designation' => 'Officer',
                'page' => 2,
                'evil_param' => 'drop',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/members/show')
                ->where('rosterReturnQuery', [
                    'search' => 'Santos',
                    'classification' => (string) $classification->id,
                    'designation' => 'Officer',
                    'page' => '2',
                ])
            );
    }

    public function test_staff_member_detail_omits_default_page_one_and_empty_filters_from_roster_return_query(): void
    {
        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::BrowseRoster);

        $member = Member::factory()->create();

        $this->actingAs($staff)
            ->get(route('staff.members.show', [
                'member' => $member,
                'search' => '   ',
                'page' => '1',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/members/show')
                ->where('rosterReturnQuery', [])
            );
    }

    public function test_member_edit_rejects_invalid_designations_with_designations_error_key(): void
    {
        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::BrowseRoster);
        $staff->grantPermission(Permission::ManageMembers);

        $member = Member::factory()->create();

        $this->actingAs($staff)
            ->from(route('staff.members.edit', $member))
            ->patch(route('staff.members.update', $member), [
                'first_name' => $member->first_name,
                'middle_name' => $member->middle_name,
                'last_name' => $member->last_name,
                'membership_classification_id' => $member->membership_classification_id,
                'standing' => $member->standing->value,
                'designations' => 'not-an-array',
            ])
            ->assertRedirect(route('staff.members.edit', $member))
            ->assertSessionHasErrors('designations');
    }

    public function test_member_profile_exposes_read_only_sign_in_account_identity_separately_from_contact_email(): void
    {
        $member = Member::factory()->create([
            'contact_email' => 'contact.separate@synthetic.acms.test',
        ]);
        $user = User::factory()->forMember($member)->create([
            'email' => 'signin.separate@synthetic.acms.test',
        ]);

        $this->actingAs($user)
            ->get(route('member.profile.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('member/profile')
                ->where('member.contactEmail', 'contact.separate@synthetic.acms.test')
                ->where('auth.account.email', 'signin.separate@synthetic.acms.test')
            );
    }
}
