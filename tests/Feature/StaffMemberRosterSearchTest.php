<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\LegacyIdentityCandidate;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffMemberRosterSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_operator_searches_roster_case_insensitively_by_name_pma_and_prc_with_preserved_state(): void
    {
        $regular = MembershipClassification::activeDefault();
        $life = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $elena = Member::factory()->forClassification($life)->create([
            'first_name' => 'Elena',
            'middle_name' => 'Cruz',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SYN-1001',
            'prc_number' => '0091001',
            'designations' => ['Past President'],
        ]);

        $marco = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Marco',
            'middle_name' => 'Dizon',
            'last_name' => 'Reyes',
            'pma_number' => 'PMA-SYN-1002',
            'prc_number' => '0091002',
            'designations' => ['Officer'],
        ]);

        $ana = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Ana',
            'middle_name' => 'Alvarez',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SYN-1003',
            'prc_number' => '0091003',
            'designations' => [],
        ]);

        LegacyIdentityCandidate::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SYN-1001',
            'prc_number' => '0091001',
            'resolved_member_id' => null,
        ]);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::BrowseRoster);

        $this->actingAs($operator)
            ->get('/staff/members?search=santos')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/index')
                ->where('filters.search', 'santos')
                ->where('filters.classification', null)
                ->where('filters.designation', null)
                ->has('members', 2)
                ->where('members.0.id', (string) $ana->id)
                ->where('members.1.id', (string) $elena->id)
            );

        $this->actingAs($operator)
            ->get('/staff/members?search=dizon')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.search', 'dizon')
                ->has('members', 1)
                ->where('members.0.id', (string) $marco->id)
            );

        $this->actingAs($operator)
            ->get('/staff/members?search=elena+santos')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('members', 1)
                ->where('members.0.id', (string) $elena->id)
            );

        $this->actingAs($operator)
            ->get('/staff/members?search=pma-syn-1002')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.search', 'pma-syn-1002')
                ->has('members', 1)
                ->where('members.0.id', (string) $marco->id)
            );

        $this->actingAs($operator)
            ->get('/staff/members?search=0091001')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.search', '0091001')
                ->has('members', 1)
                ->where('members.0.id', (string) $elena->id)
                ->missing('members.0.prcNumber')
            );

        $this->actingAs($operator)
            ->get('/staff/members?search=%25')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.search', '%')
                ->where('members', [])
            );
    }

    public function test_authorized_operator_filters_roster_by_active_or_inactive_classification_and_designation(): void
    {
        $regular = MembershipClassification::activeDefault();
        $inactiveHonorary = MembershipClassification::factory()->inactive()->create([
            'name' => 'Honorary Member',
            'is_default' => false,
        ]);

        $elena = Member::factory()->forClassification($inactiveHonorary)->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-FILT-1',
            'designations' => ['Past President'],
        ]);

        $marco = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
            'pma_number' => 'PMA-FILT-2',
            'designations' => ['Past President', 'Officer'],
        ]);

        $clara = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Clara',
            'last_name' => 'Bautista',
            'pma_number' => 'PMA-FILT-3',
            'designations' => ['Officer'],
        ]);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::BrowseRoster);

        $this->actingAs($operator)
            ->get("/staff/members?classification={$inactiveHonorary->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.classification', (string) $inactiveHonorary->id)
                ->has('members', 1)
                ->where('members.0.id', (string) $elena->id)
                ->where('members.0.membershipClassification', 'Honorary Member')
                ->has('filterOptions.classifications', 2)
                ->where('filterOptions.designations', ['Past President', 'Officer'])
            );

        $this->actingAs($operator)
            ->get('/staff/members?designation=Officer')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.designation', 'Officer')
                ->has('members', 2)
                ->where('members.0.id', (string) $clara->id)
                ->where('members.1.id', (string) $marco->id)
            );

        $this->actingAs($operator)
            ->get("/staff/members?search=reyes&classification={$regular->id}&designation=Past+President")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters', [
                    'search' => 'reyes',
                    'classification' => (string) $regular->id,
                    'designation' => 'Past President',
                    'standing' => null,
                    'view' => 'summary',
                ])
                ->has('members', 1)
                ->where('members.0.id', (string) $marco->id)
            );

        $this->actingAs($operator)
            ->get('/staff/members?search=no-such-member&designation=Officer')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.search', 'no-such-member')
                ->where('filters.designation', 'Officer')
                ->where('members', [])
            );

        $this->actingAs($operator)
            ->get('/staff/members?classification=not-a-valid-id')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.classification', null)
                ->has('members', 3)
            );
    }

    public function test_unauthorized_users_cannot_probe_roster_using_search_or_filter_parameters(): void
    {
        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SECRET-888',
            'prc_number' => '0098888',
        ]);

        $ordinaryAccount = User::factory()->forMember($member)->create();

        $this->get('/staff/members?search=0098888')
            ->assertRedirect('/login');

        $this->actingAs($ordinaryAccount)
            ->get('/staff/members?search=0098888&designation=Past+President')
            ->assertForbidden()
            ->assertDontSee('PMA-SECRET-888');
    }
}
