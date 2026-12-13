<?php

namespace Tests\Feature;

use App\Enums\MemberAdminEventType;
use App\Enums\MemberStanding;
use App\Enums\Permission;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\MembershipClassification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffMemberManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_enrollment_routes_deny_guests_members_with_designations_outsiders_and_other_staff_permissions(): void
    {
        $regular = MembershipClassification::activeDefault();

        $this->get('/staff/members/create')->assertRedirect('/login');
        $this->post('/staff/members', [
            'first_name' => 'Unauthorized',
            'last_name' => 'Attempt',
        ])->assertRedirect('/login');

        $designatedMember = Member::factory()->create([
            'membership_classification' => 'Life Member - Past President',
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberAccount = User::factory()->forMember($designatedMember)->create();

        $outsider = User::factory()->create(['member_id' => null]);

        $rosterOnly = User::factory()->create(['member_id' => null]);
        $rosterOnly->grantPermission(Permission::BrowseRoster);

        $classificationsOnly = User::factory()->create(['member_id' => null]);
        $classificationsOnly->grantPermission(Permission::ManageClassifications);

        $provisionOnly = User::factory()->create(['member_id' => null]);
        $provisionOnly->grantPermission(Permission::ProvisionAccounts);

        foreach ([$memberAccount, $outsider, $rosterOnly, $classificationsOnly, $provisionOnly] as $actor) {
            $this->actingAs($actor)
                ->get('/staff/members/create')
                ->assertForbidden();

            $this->actingAs($actor)
                ->post('/staff/members', [
                    'first_name' => 'Blocked',
                    'last_name' => 'Enrollee',
                    'membership_classification_id' => $regular->id,
                ])
                ->assertForbidden();
        }

        $this->assertSame(1, Member::query()->count());
        $this->assertSame(0, MemberAdminEvent::query()->count());
    }

    public function test_authorized_staff_can_enroll_member_defaulting_to_regular_member_with_atomic_pii_free_audit_and_no_signin_account(): void
    {
        $regular = MembershipClassification::activeDefault();
        $inactiveClassification = MembershipClassification::factory()->inactive()->create([
            'name' => 'Retired Category',
        ]);

        $staffManager = User::factory()->create([
            'email' => 'manager.members@synthetic.acms.test',
            'member_id' => null,
        ]);
        $staffManager->grantPermission(Permission::ManageMembers);
        $staffManager->grantPermission(Permission::BrowseRoster);

        $this->actingAs($staffManager)
            ->get('/staff/members/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/create')
                ->where('defaultClassificationId', (string) $regular->id)
                ->has('classifications', 1)
                ->where('classifications.0.id', (string) $regular->id)
                ->where('classifications.0.name', 'Regular Member')
                ->where('designations', ['Past President', 'Officer'])
            );

        $loggedMessages = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        $response = $this->actingAs($staffManager)
            ->post('/staff/members', [
                'first_name' => 'Carmen',
                'middle_name' => 'Lopez',
                'last_name' => 'Dela Cruz',
                'pma_number' => 'PMA-SYN-7101',
                'prc_number' => '0097101',
                'contact_email' => 'carmen.delacruz@synthetic.acms.test',
                'phone' => '+63 917 555 7101',
                'mailing_address' => '710 Synthetic Health Blvd, Angeles City',
                'birth_date' => '1985-06-15',
                'field_of_practice' => 'Family Medicine',
                'licence_expiry_date' => '2029-06-15',
                'external_approval_reference' => 'BOARD-RES-2026-041',
            ]);

        $member = Member::query()->where('pma_number', 'PMA-SYN-7101')->firstOrFail();

        $response
            ->assertRedirect("/staff/members/{$member->id}")
            ->assertSessionHas('status', 'Member record has been created.');

        $this->assertSame('Carmen', $member->first_name);
        $this->assertSame('Lopez', $member->middle_name);
        $this->assertSame('Dela Cruz', $member->last_name);
        $this->assertSame($regular->id, $member->membership_classification_id);
        $this->assertSame('Regular Member', $member->membership_classification);
        $this->assertSame(MemberStanding::Active, $member->standing);
        $this->assertSame([], $member->designations);
        $this->assertNull($member->historical_classification);
        $this->assertNull($member->signInAccount);
        $this->assertSame(1, User::query()->count());

        $auditEvent = MemberAdminEvent::query()->where('member_id', $member->id)->firstOrFail();
        $this->assertSame($staffManager->id, $auditEvent->actor_user_id);
        $this->assertSame(MemberAdminEventType::Created, $auditEvent->event_type);
        $this->assertSame('BOARD-RES-2026-041', $auditEvent->external_approval_reference);
        $this->assertNotNull($auditEvent->occurred_at);
        $this->assertContains('first_name', $auditEvent->changed_fields);
        $this->assertContains('last_name', $auditEvent->changed_fields);
        $this->assertContains('membership_classification_id', $auditEvent->changed_fields);
        $this->assertContains('contact_email', $auditEvent->changed_fields);
        $this->assertContains('standing', $auditEvent->changed_fields);

        $serializedAudit = json_encode($auditEvent->changed_fields, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('Carmen', $serializedAudit);
        $this->assertStringNotContainsString('Dela Cruz', $serializedAudit);
        $this->assertStringNotContainsString('carmen.delacruz@synthetic.acms.test', $serializedAudit);
        $this->assertStringNotContainsString('0097101', $serializedAudit);
        $this->assertStringNotContainsString('+63 917 555 7101', $serializedAudit);

        $combinedLogs = implode("\n", $loggedMessages);
        $this->assertStringNotContainsString('Carmen', $combinedLogs);
        $this->assertStringNotContainsString('carmen.delacruz@synthetic.acms.test', $combinedLogs);
        $this->assertStringNotContainsString('0097101', $combinedLogs);
        $this->assertStringNotContainsString('+63 917 555 7101', $combinedLogs);

        $this->actingAs($staffManager)
            ->post('/staff/members', [
                'first_name' => 'Rejected',
                'last_name' => 'InactiveClass',
                'membership_classification_id' => $inactiveClassification->id,
            ])
            ->assertSessionHasErrors('membership_classification_id');
    }

    public function test_authorized_staff_can_override_classification_and_assign_separate_designations_on_enrollment(): void
    {
        $lifeMember = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $staffManager = User::factory()->create([
            'email' => 'manager.only@synthetic.acms.test',
            'member_id' => null,
        ]);
        $staffManager->grantPermission(Permission::ManageMembers);

        $response = $this->actingAs($staffManager)
            ->post('/staff/members', [
                'first_name' => 'Roberto',
                'last_name' => 'Mendoza',
                'membership_classification_id' => $lifeMember->id,
                'designations' => ['Officer', 'Past President', 'Officer'],
            ]);

        $member = Member::query()->where('last_name', 'Mendoza')->firstOrFail();

        $response->assertRedirect("/staff/members/{$member->id}/edit");

        $this->assertSame($lifeMember->id, $member->membership_classification_id);
        $this->assertSame('Life Member', $member->membership_classification);
        $this->assertSame(['Past President', 'Officer'], $member->designations);
        $this->assertSame(MemberStanding::Active, $member->standing);
        $this->assertNull($member->signInAccount);
    }

    public function test_edit_routes_deny_unauthorized_actors_and_no_hard_delete_route_exists(): void
    {
        $targetMember = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
        ]);

        $this->get("/staff/members/{$targetMember->id}/edit")->assertRedirect('/login');
        $this->patch("/staff/members/{$targetMember->id}", [
            'first_name' => 'Tampered',
            'last_name' => 'Santos',
        ])->assertRedirect('/login');

        $memberAccount = User::factory()->forMember($targetMember)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $rosterOnly = User::factory()->create(['member_id' => null]);
        $rosterOnly->grantPermission(Permission::BrowseRoster);

        $classificationsOnly = User::factory()->create(['member_id' => null]);
        $classificationsOnly->grantPermission(Permission::ManageClassifications);

        $provisionOnly = User::factory()->create(['member_id' => null]);
        $provisionOnly->grantPermission(Permission::ProvisionAccounts);

        foreach ([$memberAccount, $outsider, $rosterOnly, $classificationsOnly, $provisionOnly] as $actor) {
            $this->actingAs($actor)
                ->get("/staff/members/{$targetMember->id}/edit")
                ->assertForbidden();

            $this->actingAs($actor)
                ->get('/staff/members/99999999/edit')
                ->assertForbidden();

            $this->actingAs($actor)
                ->patch("/staff/members/{$targetMember->id}", [
                    'first_name' => 'Blocked',
                    'last_name' => 'Santos',
                ])
                ->assertForbidden();

            $this->actingAs($actor)
                ->patch('/staff/members/99999999', [
                    'first_name' => 'Blocked',
                    'last_name' => 'Santos',
                ])
                ->assertForbidden();
        }

        $staffManager = User::factory()->create(['member_id' => null]);
        $staffManager->grantPermission(Permission::ManageMembers);

        $this->actingAs($staffManager)
            ->delete("/staff/members/{$targetMember->id}")
            ->assertStatus(405);

        $this->actingAs($staffManager)
            ->put("/staff/members/{$targetMember->id}", [
                'first_name' => 'Elena',
                'last_name' => 'Santos',
            ])
            ->assertStatus(405);

        $this->assertDatabaseHas('members', [
            'id' => $targetMember->id,
            'first_name' => 'Elena',
        ]);
        $this->assertSame(0, MemberAdminEvent::query()->count());
    }

    public function test_authorized_staff_can_edit_member_preserving_provenance_and_signin_identity_with_pii_free_audit(): void
    {
        $regular = MembershipClassification::activeDefault();
        $lifeMember = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $member = Member::factory()
            ->forClassification($regular)
            ->withHistoricalProvenance(
                'synthetic-legacy-2026-12',
                'legacy_members',
                'syn-edit-2001',
                'Regular Member - Legacy',
            )
            ->create([
                'first_name' => 'Marco',
                'middle_name' => 'Dizon',
                'last_name' => 'Reyes',
                'pma_number' => 'PMA-OLD-2001',
                'prc_number' => '0092001',
                'contact_email' => 'marco.old.contact@synthetic.acms.test',
                'phone' => '+63 918 555 2001',
                'mailing_address' => '100 Old Clinic Rd, Angeles City',
                'birth_date' => '1980-05-10',
                'field_of_practice' => 'Pediatrics',
                'licence_expiry_date' => '2027-05-10',
                'designations' => [],
                'standing' => MemberStanding::Active->value,
            ]);

        $linkedAccount = User::factory()->forMember($member)->create([
            'email' => 'marco.signin.immutable@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
        ]);

        $staffManager = User::factory()->create([
            'email' => 'manager.editor@synthetic.acms.test',
            'member_id' => null,
        ]);
        $staffManager->grantPermission(Permission::ManageMembers);
        $staffManager->grantPermission(Permission::BrowseRoster);

        $this->actingAs($staffManager)
            ->get("/staff/members/{$member->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/edit')
                ->where('member.id', (string) $member->id)
                ->where('member.standing', 'active')
                ->where('member.historicalClassification', 'Regular Member - Legacy')
                ->missing('member.password')
                ->missing('member.signInAccount')
            );

        $loggedMessages = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        $payload = [
            'first_name' => 'Marco Antonio',
            'middle_name' => 'D.',
            'last_name' => 'Reyes-Cruz',
            'pma_number' => 'PMA-NEW-2001',
            'prc_number' => '0099901',
            'contact_email' => 'marco.new.contact@synthetic.acms.test',
            'phone' => '+63 918 555 9901',
            'mailing_address' => '200 New Medical Plaza, Angeles City',
            'birth_date' => '1980-05-11',
            'field_of_practice' => 'Cardiology',
            'licence_expiry_date' => '2030-05-10',
            'membership_classification_id' => $lifeMember->id,
            'designations' => ['Officer', 'Past President'],
            'standing' => MemberStanding::Inactive->value,
            'external_approval_reference' => 'MEMO-2026-88',
            'change_reason' => 'Approved synthetic member record correction.',
            'historical_classification' => 'Attempted Overwrite',
            'legacy_source_dataset' => 'tampered-dataset',
            'legacy_source_collection' => 'tampered-collection',
            'legacy_source_record_ref' => 'tampered-ref',
        ];

        $this->actingAs($staffManager)
            ->patch("/staff/members/{$member->id}", $payload)
            ->assertRedirect("/staff/members/{$member->id}")
            ->assertSessionHas('status', 'Member record has been updated.');

        $member->refresh();
        $linkedAccount->refresh();

        $this->assertSame('Marco Antonio', $member->first_name);
        $this->assertSame('D.', $member->middle_name);
        $this->assertSame('Reyes-Cruz', $member->last_name);
        $this->assertSame('PMA-NEW-2001', $member->pma_number);
        $this->assertSame('0099901', $member->prc_number);
        $this->assertSame('marco.new.contact@synthetic.acms.test', $member->contact_email);
        $this->assertSame('+63 918 555 9901', $member->phone);
        $this->assertSame('200 New Medical Plaza, Angeles City', $member->mailing_address);
        $this->assertSame('1980-05-11', $member->birth_date?->format('Y-m-d'));
        $this->assertSame('Cardiology', $member->field_of_practice);
        $this->assertSame('2030-05-10', $member->licence_expiry_date?->format('Y-m-d'));
        $this->assertSame($lifeMember->id, $member->membership_classification_id);
        $this->assertSame('Life Member', $member->membership_classification);
        $this->assertSame(['Past President', 'Officer'], $member->designations);
        $this->assertSame(MemberStanding::Inactive, $member->standing);

        $this->assertSame('Regular Member - Legacy', $member->historical_classification);
        $this->assertSame('synthetic-legacy-2026-12', $member->legacy_source_dataset);
        $this->assertSame('legacy_members', $member->legacy_source_collection);
        $this->assertSame('syn-edit-2001', $member->legacy_source_record_ref);

        $this->assertSame('marco.signin.immutable@synthetic.acms.test', $linkedAccount->email);
        $this->assertSame($member->id, $linkedAccount->member_id);

        $auditEvent = MemberAdminEvent::query()->where('member_id', $member->id)->firstOrFail();
        $this->assertSame($staffManager->id, $auditEvent->actor_user_id);
        $this->assertSame(MemberAdminEventType::Updated, $auditEvent->event_type);
        $this->assertSame('MEMO-2026-88', $auditEvent->external_approval_reference);
        $this->assertSame([
            'birth_date',
            'contact_email',
            'designations',
            'field_of_practice',
            'first_name',
            'last_name',
            'licence_expiry_date',
            'mailing_address',
            'membership_classification_id',
            'middle_name',
            'phone',
            'pma_number',
            'prc_number',
            'standing',
        ], $auditEvent->changed_fields);

        $serializedAudit = json_encode($auditEvent->changed_fields, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('Marco Antonio', $serializedAudit);
        $this->assertStringNotContainsString('marco.new.contact@synthetic.acms.test', $serializedAudit);
        $this->assertStringNotContainsString('0099901', $serializedAudit);

        $combinedLogs = implode("\n", $loggedMessages);
        $this->assertStringNotContainsString('Marco Antonio', $combinedLogs);
        $this->assertStringNotContainsString('marco.new.contact@synthetic.acms.test', $combinedLogs);
        $this->assertStringNotContainsString('0099901', $combinedLogs);

        $this->actingAs($staffManager)
            ->patch("/staff/members/{$member->id}", $payload)
            ->assertRedirect("/staff/members/{$member->id}")
            ->assertSessionHas('status', 'No member changes were recorded.');

        $this->assertSame(1, MemberAdminEvent::query()->where('member_id', $member->id)->count());
    }

    public function test_inactive_and_resigned_members_retain_record_and_signin_access(): void
    {
        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'standing' => MemberStanding::Active->value,
        ]);

        $account = User::factory()->forMember($member)->create([
            'email' => 'elena.resigned.test@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
        ]);

        $staffManager = User::factory()->create(['member_id' => null]);
        $staffManager->grantPermission(Permission::ManageMembers);

        foreach ([MemberStanding::Inactive, MemberStanding::Resigned] as $standing) {
            $this->actingAs($staffManager)
                ->patch("/staff/members/{$member->id}", [
                    'first_name' => $member->first_name,
                    'last_name' => $member->last_name,
                    'membership_classification_id' => $member->membership_classification_id,
                    'designations' => $member->designations,
                    'standing' => $standing->value,
                    'external_approval_reference' => 'SYN-STANDING-'.strtoupper($standing->value),
                    'change_reason' => 'Approved synthetic standing transition to '.$standing->label().'.',
                ])
                ->assertRedirect("/staff/members/{$member->id}/edit");

            $this->assertSame($standing, $member->fresh()?->standing);

            $this->post('/logout');

            $this->post('/login', [
                'email' => 'elena.resigned.test@synthetic.acms.test',
                'password' => 'AcmsSynthetic!2026',
            ])->assertRedirect('/profile');

            $this->actingAs($account)
                ->get('/profile')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('member/profile')
                    ->where('member.id', (string) $member->id)
                );

            $this->post('/logout');
        }
    }

    public function test_edit_allows_retaining_existing_deactivated_classification_but_rejects_switching_to_another_deactivated_one(): void
    {
        $currentDeactivated = MembershipClassification::factory()->inactive()->create([
            'name' => 'Legacy Fellow',
        ]);
        $otherDeactivated = MembershipClassification::factory()->inactive()->create([
            'name' => 'Archived Associate',
        ]);

        $member = Member::factory()
            ->forClassification($currentDeactivated)
            ->create([
                'first_name' => 'Liza',
                'last_name' => 'Villanueva',
                'phone' => '+63 917 555 1111',
            ]);

        $staffManager = User::factory()->create(['member_id' => null]);
        $staffManager->grantPermission(Permission::ManageMembers);

        $this->actingAs($staffManager)
            ->patch("/staff/members/{$member->id}", [
                'first_name' => 'Liza',
                'last_name' => 'Villanueva',
                'phone' => '+63 917 555 2222',
                'membership_classification_id' => $currentDeactivated->id,
                'designations' => [],
                'standing' => MemberStanding::Active->value,
            ])
            ->assertRedirect("/staff/members/{$member->id}/edit");

        $member->refresh();
        $this->assertSame($currentDeactivated->id, $member->membership_classification_id);
        $this->assertSame('+63 917 555 2222', $member->phone);

        $this->actingAs($staffManager)
            ->patch("/staff/members/{$member->id}", [
                'first_name' => 'Liza',
                'last_name' => 'Villanueva',
                'membership_classification_id' => $otherDeactivated->id,
                'designations' => [],
                'standing' => MemberStanding::Active->value,
            ])
            ->assertSessionHasErrors('membership_classification_id');

        $this->assertSame($currentDeactivated->id, $member->fresh()?->membership_classification_id);
    }
}
