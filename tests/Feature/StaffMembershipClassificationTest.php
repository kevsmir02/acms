<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffMembershipClassificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_classification_management_routes_deny_guests_ordinary_members_outsiders_and_roster_only_staff_with_zero_writes(): void
    {
        $existing = MembershipClassification::factory()->create([
            'name' => 'Associate Member',
            'description' => 'Initial description',
            'is_active' => true,
            'is_default' => false,
        ]);

        $designatedMember = Member::factory()->create([
            'membership_classification' => 'Life Member - Past President',
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberAccount = User::factory()->forMember($designatedMember)->create();

        $outsiderAccount = User::factory()->create(['member_id' => null]);

        $rosterOnlyStaff = User::factory()->create(['member_id' => null]);
        $rosterOnlyStaff->grantPermission(Permission::BrowseRoster);

        $initialCount = MembershipClassification::query()->count();

        $this->get('/staff/classifications')->assertRedirect('/login');
        $this->post('/staff/classifications', ['name' => 'Guest Created'])->assertRedirect('/login');
        $this->patch("/staff/classifications/{$existing->id}", ['name' => 'Guest Renamed'])->assertRedirect('/login');
        $this->post("/staff/classifications/{$existing->id}/deactivate")->assertRedirect('/login');

        foreach ([$memberAccount, $outsiderAccount, $rosterOnlyStaff] as $unauthorizedUser) {
            $this->actingAs($unauthorizedUser)
                ->get('/staff/classifications')
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->post('/staff/classifications', [
                    'name' => 'Unauthorized Classification',
                    'description' => 'Should never persist',
                ])
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->patch("/staff/classifications/{$existing->id}", [
                    'name' => 'Tampered Name',
                    'description' => 'Tampered description',
                ])
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->patch('/staff/classifications/99999999', [
                    'name' => 'Missing Record Probe',
                ])
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->post("/staff/classifications/{$existing->id}/deactivate")
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->post('/staff/classifications/99999999/deactivate')
                ->assertForbidden();
        }

        $this->assertSame($initialCount, MembershipClassification::query()->count());
        $existing->refresh();
        $this->assertSame('Associate Member', $existing->name);
        $this->assertSame('Initial description', $existing->description);
        $this->assertTrue($existing->is_active);
    }

    public function test_authorized_operator_lists_active_and_inactive_classifications_in_deterministic_order(): void
    {
        $regular = MembershipClassification::activeDefault();
        $life = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'description' => 'Long-standing society members.',
            'is_active' => true,
            'is_default' => false,
        ]);
        $associate = MembershipClassification::factory()->create([
            'name' => 'Associate Member',
            'description' => null,
            'is_active' => true,
            'is_default' => false,
        ]);
        $legacyInactive = MembershipClassification::factory()->inactive()->create([
            'name' => 'Honorary Member',
            'description' => 'Retired category.',
            'is_default' => false,
        ]);

        Member::factory()->forClassification($life)->create();
        Member::factory()->forClassification($life)->create();
        Member::factory()->forClassification($legacyInactive)->create();

        $operator = User::factory()->create([
            'email' => 'operator.classifications@synthetic.acms.test',
            'member_id' => null,
        ]);
        $operator->grantPermission(Permission::ManageClassifications);

        $this->actingAs($operator)
            ->get('/staff/classifications')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/classifications/index')
                ->where('auth.account.id', (string) $operator->id)
                ->where('auth.account.canManageClassifications', true)
                ->where('auth.account.canBrowseRoster', false)
                ->has('classifications', 4)
                ->where('classifications.0', [
                    'id' => (string) $regular->id,
                    'name' => 'Regular Member',
                    'description' => $regular->description,
                    'isActive' => true,
                    'isDefault' => true,
                    'memberCount' => 0,
                    'createdAt' => $regular->created_at?->toIso8601String(),
                    'updatedAt' => $regular->updated_at?->toIso8601String(),
                    'legacySourceRecordRef' => null,
                    'legacySourceCreatedAt' => null,
                    'legacySourceUpdatedAt' => null,
                ])
                ->where('classifications.1', [
                    'id' => (string) $associate->id,
                    'name' => 'Associate Member',
                    'description' => null,
                    'isActive' => true,
                    'isDefault' => false,
                    'memberCount' => 0,
                    'createdAt' => $associate->created_at?->toIso8601String(),
                    'updatedAt' => $associate->updated_at?->toIso8601String(),
                    'legacySourceRecordRef' => null,
                    'legacySourceCreatedAt' => null,
                    'legacySourceUpdatedAt' => null,
                ])
                ->where('classifications.2', [
                    'id' => (string) $life->id,
                    'name' => 'Life Member',
                    'description' => 'Long-standing society members.',
                    'isActive' => true,
                    'isDefault' => false,
                    'memberCount' => 2,
                    'createdAt' => $life->created_at?->toIso8601String(),
                    'updatedAt' => $life->updated_at?->toIso8601String(),
                    'legacySourceRecordRef' => null,
                    'legacySourceCreatedAt' => null,
                    'legacySourceUpdatedAt' => null,
                ])
                ->where('classifications.3', [
                    'id' => (string) $legacyInactive->id,
                    'name' => 'Honorary Member',
                    'description' => 'Retired category.',
                    'isActive' => false,
                    'isDefault' => false,
                    'memberCount' => 1,
                    'createdAt' => $legacyInactive->created_at?->toIso8601String(),
                    'updatedAt' => $legacyInactive->updated_at?->toIso8601String(),
                    'legacySourceRecordRef' => null,
                    'legacySourceCreatedAt' => null,
                    'legacySourceUpdatedAt' => null,
                ])
            );
    }

    public function test_authorized_operator_creates_classification_and_rejects_invalid_or_duplicate_names(): void
    {
        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageClassifications);

        $this->actingAs($operator)
            ->from('/staff/classifications')
            ->post('/staff/classifications', [
                'name' => '  Emeritus Member  ',
                'description' => '  Senior physician recognized by the society.  ',
                'is_default' => true,
                'is_active' => false,
            ])
            ->assertRedirect('/staff/classifications')
            ->assertSessionHas('status', 'Classification "Emeritus Member" has been created.');

        $created = MembershipClassification::query()
            ->where('name', 'Emeritus Member')
            ->firstOrFail();

        $this->assertSame('Senior physician recognized by the society.', $created->description);
        $this->assertTrue($created->is_active);
        $this->assertFalse($created->is_default);

        $this->actingAs($operator)
            ->from('/staff/classifications')
            ->post('/staff/classifications', [
                'name' => '  emeritus member ',
                'description' => 'Duplicate case variant',
            ])
            ->assertRedirect('/staff/classifications')
            ->assertSessionHasErrors('name');

        $this->actingAs($operator)
            ->from('/staff/classifications')
            ->post('/staff/classifications', [
                'name' => '   ',
                'description' => str_repeat('x', 501),
            ])
            ->assertRedirect('/staff/classifications')
            ->assertSessionHasErrors(['name', 'description']);

        $this->assertSame(2, MembershipClassification::query()->count());

        $this->actingAs($operator)
            ->delete("/staff/classifications/{$created->id}")
            ->assertStatus(405);
    }

    public function test_authorized_operator_edits_classification_preserving_member_historical_provenance_and_ignoring_status_tampering(): void
    {
        $classification = MembershipClassification::factory()->create([
            'name' => 'Associate Member',
            'description' => 'Original description',
            'is_active' => true,
            'is_default' => false,
        ]);

        $other = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $member = Member::factory()
            ->forClassification($classification)
            ->create([
                'first_name' => 'Clara',
                'last_name' => 'Bautista',
                'historical_classification' => 'Legacy Associate 2019',
                'legacy_source_dataset' => 'synthetic-legacy-2026-12',
                'legacy_source_collection' => 'legacy_members',
                'legacy_source_record_ref' => 'syn-edit-1001',
            ]);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageClassifications);
        $operator->grantPermission(Permission::BrowseRoster);

        $this->actingAs($operator)
            ->from('/staff/classifications')
            ->patch("/staff/classifications/{$classification->id}", [
                'name' => '  Affiliate Member  ',
                'description' => '  Updated affiliate description.  ',
                'is_active' => false,
                'is_default' => true,
            ])
            ->assertRedirect('/staff/classifications')
            ->assertSessionHas('status', 'Classification "Affiliate Member" has been updated.');

        $classification->refresh();
        $this->assertSame('Affiliate Member', $classification->name);
        $this->assertSame('Updated affiliate description.', $classification->description);
        $this->assertTrue($classification->is_active);
        $this->assertFalse($classification->is_default);

        $member->refresh();
        $this->assertSame($classification->id, $member->membership_classification_id);
        $this->assertSame('Affiliate Member', $member->membership_classification);
        $this->assertSame('Legacy Associate 2019', $member->historical_classification);
        $this->assertSame('synthetic-legacy-2026-12', $member->legacy_source_dataset);
        $this->assertSame('legacy_members', $member->legacy_source_collection);
        $this->assertSame('syn-edit-1001', $member->legacy_source_record_ref);

        $this->actingAs($operator)
            ->get("/staff/members/{$member->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('member.membershipClassification', 'Affiliate Member')
                ->where('member.historicalClassification', 'Legacy Associate 2019')
            );

        $this->actingAs($operator)
            ->from('/staff/classifications')
            ->patch("/staff/classifications/{$classification->id}", [
                'name' => 'life member',
                'description' => 'Colliding name',
            ])
            ->assertRedirect('/staff/classifications')
            ->assertSessionHasErrors('name');

        $this->actingAs($operator)
            ->from('/staff/classifications')
            ->patch("/staff/classifications/{$classification->id}", [
                'name' => 'Affiliate Member',
                'description' => '',
            ])
            ->assertRedirect('/staff/classifications')
            ->assertSessionHasNoErrors();

        $classification->refresh();
        $this->assertNull($classification->description);

        $this->actingAs($operator)
            ->patch('/staff/classifications/99999999', [
                'name' => 'Nonexistent Record',
            ])
            ->assertNotFound();

        $this->assertSame('Life Member', $other->fresh()->name);
    }

    public function test_deactivating_non_default_classification_preserves_member_labels_and_excludes_it_from_selectable_options(): void
    {
        $classification = MembershipClassification::factory()->create([
            'name' => 'Honorary Member',
            'description' => 'Non-default society category.',
            'is_active' => true,
            'is_default' => false,
        ]);

        $member = Member::factory()
            ->forClassification($classification)
            ->create([
                'first_name' => 'Elena',
                'last_name' => 'Santos',
                'historical_classification' => 'Honorary Member - 2020',
                'legacy_source_dataset' => 'synthetic-legacy-2026-12',
                'legacy_source_collection' => 'legacy_members',
                'legacy_source_record_ref' => 'syn-deact-1001',
            ]);
        $memberAccount = User::factory()->forMember($member)->create();

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageClassifications);
        $operator->grantPermission(Permission::BrowseRoster);

        $this->actingAs($operator)
            ->from('/staff/classifications')
            ->post("/staff/classifications/{$classification->id}/deactivate")
            ->assertRedirect('/staff/classifications')
            ->assertSessionHas('status', 'Classification "Honorary Member" has been deactivated.');

        $classification->refresh();
        $this->assertFalse($classification->is_active);
        $this->assertFalse($classification->is_default);

        $this->assertNotContains(
            $classification->id,
            MembershipClassification::selectableOptions()->pluck('id')->all(),
        );
        $this->assertContains(
            $classification->id,
            MembershipClassification::filterOptions()->pluck('id')->all(),
        );

        $this->actingAs($operator)
            ->get('/staff/members')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('members.0.membershipClassification', 'Honorary Member')
            );

        $this->actingAs($operator)
            ->get("/staff/members/{$member->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('member.membershipClassification', 'Honorary Member')
                ->where('member.historicalClassification', 'Honorary Member - 2020')
            );

        $this->actingAs($memberAccount)
            ->get('/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('member.membershipClassification', 'Honorary Member')
            );

        $this->actingAs($operator)
            ->from('/staff/classifications')
            ->post("/staff/classifications/{$classification->id}/deactivate")
            ->assertRedirect('/staff/classifications')
            ->assertSessionHas('status', 'Classification "Honorary Member" is already inactive.');
    }

    public function test_deactivating_active_default_classification_is_refused_with_validation_feedback(): void
    {
        $regular = MembershipClassification::activeDefault();

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageClassifications);

        $this->actingAs($operator)
            ->from('/staff/classifications')
            ->post("/staff/classifications/{$regular->id}/deactivate")
            ->assertRedirect('/staff/classifications')
            ->assertSessionHasErrors([
                'classification' => 'The active default classification (Regular Member) cannot be deactivated.',
            ]);

        $regular->refresh();
        $this->assertTrue($regular->is_active);
        $this->assertTrue($regular->is_default);
    }

    public function test_classifications_only_operator_lands_on_classifications_catalogue_after_login_and_home(): void
    {
        $operator = User::factory()->create([
            'email' => 'classifications.only@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
            'member_id' => null,
        ]);
        $operator->grantPermission(Permission::ManageClassifications);

        $this->post('/login', [
            'email' => 'classifications.only@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ])->assertRedirect('/staff/classifications');

        $this->actingAs($operator)
            ->get('/')
            ->assertRedirect('/staff/classifications');
    }
}
