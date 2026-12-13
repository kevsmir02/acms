<?php

namespace Tests\Feature;

use App\Enums\ElectionVoterContactChannelStatus;
use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\ElectionVoterRollEventType;
use App\Enums\ElectionVoterRollVersionStatus;
use App\Enums\ElectionVotingStatus;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\PaymentSubmitterRole;
use App\Enums\Permission;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateRelease;
use App\Models\ConfirmedPayment;
use App\Models\Election;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollEvent;
use App\Models\ElectionVoterRollVersion;
use App\Models\FiscalYear;
use App\Models\LegacyIdentityCandidate;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use App\Support\Elections\ElectionLiveVotingGuard;
use App\Support\Elections\ElectionVoterRollEligibilityLookup;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffElectionVoterRollTest extends TestCase
{
    use RefreshDatabase;

    public function test_voter_roll_permission_is_separate_from_setup_and_wired_into_home_precedence_policy_and_inertia(): void
    {
        $this->assertSame('elections.voter_roll.manage', Permission::ManageElectionVoterRoll->value);

        $rollOfficer = User::factory()->create(['member_id' => null]);
        $rollOfficer->grantPermission(Permission::ManageElectionVoterRoll);

        $setupOperator = User::factory()->create(['member_id' => null]);
        $setupOperator->grantPermission(Permission::ManageElectionSetup);

        $observer = User::factory()->create(['member_id' => null]);
        $observer->grantPermission(Permission::ViewElections);

        $this->assertSame('staff.elections.index', $rollOfficer->permittedHomeRouteName());
        $this->assertSame('Elections', $rollOfficer->permittedHomeLabel());

        $request = Request::create('/staff/elections');
        $request->setUserResolver(static fn (): User => $rollOfficer);
        $shared = app(HandleInertiaRequests::class)->share($request);

        $this->assertTrue($shared['auth']['account']['canManageElectionVoterRoll']);
        $this->assertFalse($shared['auth']['account']['canManageElectionSetup']);
        $this->assertFalse($shared['auth']['account']['canViewElections']);

        $election = Election::factory()->create([
            'created_by_user_id' => $setupOperator->id,
            'updated_by_user_id' => $setupOperator->id,
        ]);

        $this->assertTrue(Gate::forUser($rollOfficer)->allows('viewAny', Election::class));
        $this->assertTrue(Gate::forUser($rollOfficer)->allows('viewVoterRoll', $election));
        $this->assertTrue(Gate::forUser($rollOfficer)->allows('manageVoterRoll', $election));
        $this->assertFalse(Gate::forUser($rollOfficer)->allows('manageSetup', $election));
        $this->assertFalse(Gate::forUser($rollOfficer)->allows('create', Election::class));
        $this->assertFalse(Gate::forUser($rollOfficer)->allows('openVoting', $election));

        $this->assertTrue(Gate::forUser($setupOperator)->allows('manageSetup', $election));
        $this->assertTrue(Gate::forUser($setupOperator)->allows('viewVoterRoll', $election));
        $this->assertFalse(Gate::forUser($setupOperator)->allows('manageVoterRoll', $election));

        $this->assertTrue(Gate::forUser($observer)->allows('viewVoterRoll', $election));
        $this->assertFalse(Gate::forUser($observer)->allows('manageVoterRoll', $election));
        $this->assertFalse(app(ElectionLiveVotingGuard::class)->isLiveVotingEnabled());
    }

    public function test_enforces_authorization_matrix_and_preserves_state_on_denied_voter_roll_mutations(): void
    {
        $setupOperator = User::factory()->create(['member_id' => null]);
        $setupOperator->grantPermission(Permission::ViewElections);
        $setupOperator->grantPermission(Permission::ManageElectionSetup);

        $rollOfficer = User::factory()->create(['member_id' => null]);
        $rollOfficer->grantPermission(Permission::ViewElections);
        $rollOfficer->grantPermission(Permission::ManageElectionVoterRoll);

        $observer = User::factory()->create(['member_id' => null]);
        $observer->grantPermission(Permission::ViewElections);

        $reportsStaff = User::factory()->create(['member_id' => null]);
        $reportsStaff->grantPermission(Permission::ViewFinancialReports);

        $member = Member::factory()->create();
        $memberUser = User::factory()->create(['member_id' => $member->id]);
        $outsider = User::factory()->create(['member_id' => null]);

        $election = Election::factory()->create([
            'election_code' => 'SYN-2027-ROLL-AUTH',
            'created_by_user_id' => $setupOperator->id,
            'updated_by_user_id' => $setupOperator->id,
        ]);

        $draftVersion = ElectionVoterRollVersion::factory()->create([
            'election_id' => $election->id,
            'version_number' => 1,
            'status' => ElectionVoterRollVersionStatus::Draft,
            'is_current' => false,
            'created_by_user_id' => $rollOfficer->id,
            'updated_by_user_id' => $rollOfficer->id,
        ]);

        $entry = ElectionVoterRollEntry::factory()->create([
            'election_id' => $election->id,
            'election_voter_roll_version_id' => $draftVersion->id,
            'member_id' => $member->id,
            'recorded_by_user_id' => $rollOfficer->id,
            'updated_by_user_id' => $rollOfficer->id,
        ]);

        $this->get("/staff/elections/{$election->id}/voter-roll")->assertRedirect('/login');

        foreach ([$reportsStaff, $memberUser, $outsider] as $unauthorized) {
            $this->actingAs($unauthorized)->get("/staff/elections/{$election->id}/voter-roll")->assertForbidden();
            $this->actingAs($unauthorized)->post("/staff/elections/{$election->id}/voter-roll/versions", [])->assertForbidden();
            $this->actingAs($unauthorized)->post("/staff/elections/{$election->id}/voter-roll/versions/{$draftVersion->id}/entries", [])->assertForbidden();
            $this->actingAs($unauthorized)->post("/staff/elections/{$election->id}/voter-roll/versions/{$draftVersion->id}/entries/{$entry->id}/remove", [])->assertForbidden();
            $this->actingAs($unauthorized)->delete("/staff/elections/{$election->id}/voter-roll/versions/{$draftVersion->id}/entries/{$entry->id}")->assertForbidden();
            $this->actingAs($unauthorized)->post("/staff/elections/{$election->id}/voter-roll/versions/{$draftVersion->id}/freeze", [])->assertForbidden();
        }

        foreach ([$setupOperator, $observer] as $readOnlyViewer) {
            $this->actingAs($readOnlyViewer)
                ->get("/staff/elections/{$election->id}/voter-roll")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('staff/elections/voter-roll')
                    ->where('canManageVoterRoll', false));

            $this->actingAs($readOnlyViewer)->post("/staff/elections/{$election->id}/voter-roll/versions", [
                'list_source' => 'Unauthorized source',
                'authority_reference' => 'SYN-DENIED',
            ])->assertForbidden();

            $this->actingAs($readOnlyViewer)->post("/staff/elections/{$election->id}/voter-roll/versions/{$draftVersion->id}/entries", [
                'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
                'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList->value,
                'member_id' => $member->id,
                'source_reference' => 'ROW-1',
                'authority_reference' => 'SYN-DENIED',
            ])->assertForbidden();

            $this->actingAs($readOnlyViewer)->post("/staff/elections/{$election->id}/voter-roll/versions/{$draftVersion->id}/entries/{$entry->id}/remove", [
                'authority_reference' => 'SYN-DENIED',
                'change_reason' => 'Should be forbidden.',
            ])->assertForbidden();

            $this->actingAs($readOnlyViewer)->delete("/staff/elections/{$election->id}/voter-roll/versions/{$draftVersion->id}/entries/{$entry->id}", [
                'authority_reference' => 'SYN-DENIED',
                'change_reason' => 'Should be forbidden.',
            ])->assertForbidden();

            $this->actingAs($readOnlyViewer)->post("/staff/elections/{$election->id}/voter-roll/versions/{$draftVersion->id}/freeze", [])->assertForbidden();
        }

        $this->actingAs($rollOfficer)->get('/staff/elections/create')->assertForbidden();
        $this->actingAs($rollOfficer)->post('/staff/elections', [])->assertForbidden();
        $this->actingAs($rollOfficer)->patch("/staff/elections/{$election->id}", [])->assertForbidden();
        $this->actingAs($rollOfficer)->post("/staff/elections/{$election->id}/positions", [])->assertForbidden();
        $this->actingAs($rollOfficer)->post("/staff/elections/{$election->id}/candidates", [])->assertForbidden();
        $this->actingAs($rollOfficer)->post("/staff/elections/{$election->id}/prepare", [])->assertForbidden();

        $this->assertSame(ElectionVoterRollVersionStatus::Draft, $draftVersion->fresh()?->status);
        $this->assertSame(1, ElectionVoterRollVersion::query()->count());
        $this->assertSame(1, ElectionVoterRollEntry::query()->count());
        $this->assertSame(ElectionVoterRollEntryStatus::Admitted, $entry->fresh()?->entry_status);
    }

    public function test_manages_versioned_voter_roll_v1_to_v2_with_duplicate_disputed_newly_admitted_exempt_and_removed_entries_preserving_history(): void
    {
        $setupOperator = User::factory()->create(['member_id' => null]);
        $setupOperator->grantPermission(Permission::ManageElectionSetup);

        $rollOfficer = User::factory()->create(['member_id' => null]);
        $rollOfficer->grantPermission(Permission::ViewElections);
        $rollOfficer->grantPermission(Permission::ManageElectionVoterRoll);

        $memberRegular = Member::factory()->create(['first_name' => 'Elena', 'last_name' => 'Santos']);
        $memberExempt = Member::factory()->create(['first_name' => 'Marco', 'last_name' => 'Reyes']);
        $memberNewlyAdmitted = Member::factory()->create(['first_name' => 'Clara', 'last_name' => 'Mendoza']);
        $memberDisputed = Member::factory()->create(['first_name' => 'Dante', 'last_name' => 'Villanueva']);
        $memberSecretaryContact = Member::factory()->create([
            'first_name' => 'Lorna',
            'last_name' => 'Bautista',
            'contact_email' => 'clinic.secretary@synthetic.acms.test',
        ]);

        $legacyCandidate = LegacyIdentityCandidate::query()->create([
            'legacy_source_dataset' => 'synthetic-legacy-2026-12',
            'legacy_source_collection' => 'legacy_members',
            'legacy_source_record_ref' => 'syn-roll-ambiguous-01',
            'first_name' => 'Elena',
            'middle_name' => 'C.',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SYN-AMB-1',
            'prc_number' => '0099901',
            'recorded_classification' => 'Regular Member',
            'resolved_member_id' => null,
        ]);

        $election = Election::factory()->create([
            'election_code' => 'SYN-2027-LOCAL-ROLL',
            'created_by_user_id' => $setupOperator->id,
            'updated_by_user_id' => $setupOperator->id,
        ]);

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions", [
                'list_source' => 'Synthetic Local COMELEC Certified Roll v1',
                'authority_reference' => 'SYN-LCOM-ROLL-2027-V1',
                'change_summary' => 'Initial certified eligible voter roll.',
            ])
            ->assertRedirect();

        $v1 = ElectionVoterRollVersion::query()
            ->where('election_id', $election->id)
            ->where('version_number', 1)
            ->firstOrFail();

        $this->assertSame(ElectionVoterRollVersionStatus::Draft, $v1->status);
        $this->assertFalse($v1->is_current);

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions", [
                'list_source' => 'Duplicate draft attempt',
                'authority_reference' => 'SYN-LCOM-ROLL-DUP',
            ])
            ->assertSessionHasErrors('roll');

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$v1->id}/freeze", [])
            ->assertSessionHasErrors('roll');
        $this->assertSame(ElectionVoterRollVersionStatus::Draft, $v1->fresh()?->status);

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$v1->id}/entries", [
                'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
                'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList->value,
                'member_id' => $memberRegular->id,
                'source_reference' => 'SYN-V1-ROW-001',
                'authority_reference' => 'SYN-LCOM-ROLL-2027-V1',
                'contact_channel_status' => ElectionVoterContactChannelStatus::MemberVerified->value,
            ])
            ->assertRedirect();

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$v1->id}/entries", [
                'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
                'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList->value,
                'member_id' => $memberRegular->id,
                'source_reference' => 'SYN-V1-ROW-001-DUP',
                'authority_reference' => 'SYN-LCOM-ROLL-2027-V1',
            ])
            ->assertSessionHasErrors('member_id');

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$v1->id}/entries", [
                'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
                'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedExempt->value,
                'member_id' => $memberExempt->id,
                'source_reference' => 'SYN-V1-ROW-002',
                'authority_reference' => 'SYN-LCOM-ROLL-2027-V1',
                'exception_evidence' => '',
                'exception_authority_reference' => '',
            ])
            ->assertSessionHasErrors(['exception_evidence', 'exception_authority_reference']);

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$v1->id}/entries", [
                'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
                'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedExempt->value,
                'member_id' => $memberExempt->id,
                'source_reference' => 'SYN-V1-ROW-002',
                'authority_reference' => 'SYN-LCOM-ROLL-2027-V1',
                'contact_channel_status' => ElectionVoterContactChannelStatus::Unverified->value,
                'exception_evidence' => 'Board resolution confirmed Emeritus exemption for 2027 local roll.',
                'exception_authority_reference' => 'SYN-LCOM-EXEMPT-2027-09',
            ])
            ->assertRedirect();

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$v1->id}/entries", [
                'entry_status' => ElectionVoterRollEntryStatus::HeldUnresolved->value,
                'admission_basis' => ElectionVoterRollAdmissionBasis::DuplicateIdentity->value,
                'member_id' => $memberRegular->id,
                'source_reference' => 'SYN-V1-ROW-003-DUP',
                'authority_reference' => 'SYN-LCOM-ROLL-2027-V1',
                'change_reason' => 'Duplicate row for Elena Santos in source sheet preserved as held without granting extra access.',
            ])
            ->assertRedirect();

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$v1->id}/entries", [
                'entry_status' => ElectionVoterRollEntryStatus::HeldUnresolved->value,
                'admission_basis' => ElectionVoterRollAdmissionBasis::DisputedEligibility->value,
                'member_id' => $memberDisputed->id,
                'source_reference' => 'SYN-V1-ROW-004-DISPUTE',
                'authority_reference' => 'SYN-LCOM-ROLL-2027-V1',
                'change_reason' => 'Eligibility disputed; held pending GATE-01 COMELEC ruling.',
            ])
            ->assertRedirect();

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$v1->id}/entries", [
                'entry_status' => ElectionVoterRollEntryStatus::HeldUnresolved->value,
                'admission_basis' => ElectionVoterRollAdmissionBasis::UnmatchedIdentity->value,
                'legacy_identity_candidate_id' => $legacyCandidate->id,
                'unresolved_identity_label' => 'Unmatched Legacy Name (Row 05)',
                'unresolved_identifier_reference' => 'PMA-SYN-AMB-1',
                'source_reference' => 'SYN-V1-ROW-005-UNMATCHED',
                'authority_reference' => 'SYN-LCOM-ROLL-2027-V1',
                'change_reason' => 'Ambiguous legacy record cannot be bound to a Member without independent adjudication.',
            ])
            ->assertRedirect();

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$v1->id}/entries", [
                'entry_status' => ElectionVoterRollEntryStatus::HeldUnresolved->value,
                'admission_basis' => ElectionVoterRollAdmissionBasis::ContactChannelHold->value,
                'member_id' => $memberSecretaryContact->id,
                'source_reference' => 'SYN-V1-ROW-006-CONTACT',
                'authority_reference' => 'SYN-LCOM-ROLL-2027-V1',
                'contact_channel_status' => ElectionVoterContactChannelStatus::SecretaryManaged->value,
                'change_reason' => 'Registered email is operated by clinic secretary; held without inferred access or ballot delegation.',
            ])
            ->assertRedirect();

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$v1->id}/freeze", [])
            ->assertRedirect();

        $v1->refresh();
        $this->assertSame(ElectionVoterRollVersionStatus::Frozen, $v1->status);
        $this->assertTrue($v1->is_current);
        $this->assertNotNull($v1->frozen_at);
        $this->assertEquals([
            'parent_version_number' => null,
            'admitted_count' => 2,
            'carried_forward_count' => 0,
            'newly_admitted_count' => 2,
            'exempt_count' => 1,
            'removed_count' => 0,
            'held_unresolved_count' => 4,
        ], $v1->effective_changes_snapshot);
        $this->assertSame(ElectionVotingStatus::Disabled, $election->fresh()?->voting_status);

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$v1->id}/entries", [
                'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
                'admission_basis' => ElectionVoterRollAdmissionBasis::NewlyAdmitted->value,
                'member_id' => $memberNewlyAdmitted->id,
                'source_reference' => 'SYN-V1-MUTATE',
                'authority_reference' => 'SYN-LCOM-MUTATE',
                'change_reason' => 'Should fail because v1 is frozen.',
            ])
            ->assertSessionHasErrors('roll');

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions", [
                'list_source' => 'Synthetic Local COMELEC Supplemental Roll v2',
                'authority_reference' => 'SYN-LCOM-ROLL-2027-V2',
                'change_summary' => '',
            ])
            ->assertSessionHasErrors('change_summary');

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions", [
                'list_source' => 'Synthetic Local COMELEC Supplemental Roll v2',
                'authority_reference' => 'SYN-LCOM-ROLL-2027-V2',
                'change_summary' => 'Admit newly cleared voter and remove withdrawn regular voter per supplemental order.',
            ])
            ->assertRedirect();

        $v2 = ElectionVoterRollVersion::query()
            ->where('election_id', $election->id)
            ->where('version_number', 2)
            ->firstOrFail();

        $this->assertSame($v1->id, $v2->parent_version_id);
        $this->assertSame(ElectionVoterRollVersionStatus::Draft, $v2->status);
        $this->assertSame(6, $v2->entries()->count());

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$v2->id}/entries", [
                'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
                'admission_basis' => ElectionVoterRollAdmissionBasis::NewlyAdmitted->value,
                'member_id' => $memberNewlyAdmitted->id,
                'source_reference' => 'SYN-V2-ROW-007',
                'authority_reference' => 'SYN-LCOM-ROLL-2027-V2',
                'change_reason' => 'Admitted on supplemental COMELEC resolution 2027-02.',
            ])
            ->assertRedirect();

        $v2RegularEntry = ElectionVoterRollEntry::query()
            ->where('election_voter_roll_version_id', $v2->id)
            ->where('member_id', $memberRegular->id)
            ->where('entry_status', ElectionVoterRollEntryStatus::Admitted->value)
            ->firstOrFail();

        $this->actingAs($rollOfficer)
            ->delete("/staff/elections/{$election->id}/voter-roll/versions/{$v2->id}/entries/{$v2RegularEntry->id}", [
                'authority_reference' => 'SYN-LCOM-DISCARD-BLOCKED',
                'change_reason' => 'Carried-forward admitted voters must not be silently discarded.',
            ])
            ->assertSessionHasErrors('entry');

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$v2->id}/entries/{$v2RegularEntry->id}/remove", [
                'authority_reference' => 'SYN-LCOM-REMOVE-2027-02',
                'change_reason' => 'Removed per supplemental COMELEC correction order.',
            ])
            ->assertRedirect();

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$v2->id}/freeze", [])
            ->assertRedirect();

        $v1->refresh();
        $v2->refresh();

        $this->assertFalse($v1->is_current);
        $this->assertSame(ElectionVoterRollVersionStatus::Frozen, $v1->status);
        $this->assertSame(6, $v1->entries()->count());
        $this->assertSame(2, $v1->entries()->where('entry_status', ElectionVoterRollEntryStatus::Admitted->value)->count());

        $this->assertTrue($v2->is_current);
        $this->assertSame(ElectionVoterRollVersionStatus::Frozen, $v2->status);
        $this->assertEquals([
            'parent_version_number' => 1,
            'admitted_count' => 2,
            'carried_forward_count' => 1,
            'newly_admitted_count' => 1,
            'exempt_count' => 1,
            'removed_count' => 1,
            'held_unresolved_count' => 4,
        ], $v2->effective_changes_snapshot);

        $lookup = app(ElectionVoterRollEligibilityLookup::class);
        $this->assertFalse($lookup->isMemberEligibleOnCurrentRoll($election, $memberRegular));
        $this->assertTrue($lookup->isMemberEligibleOnCurrentRoll($election, $memberExempt));
        $this->assertTrue($lookup->isMemberEligibleOnCurrentRoll($election, $memberNewlyAdmitted));
        $this->assertFalse($lookup->isMemberEligibleOnCurrentRoll($election, $memberDisputed));
        $this->assertFalse($lookup->isMemberEligibleOnCurrentRoll($election, $memberSecretaryContact));

        $this->actingAs($rollOfficer)
            ->get("/staff/elections/{$election->id}/voter-roll?version=1")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/elections/voter-roll')
                ->where('selectedVersion.versionNumber', 1)
                ->where('selectedVersion.isCurrent', false)
                ->where('selectedVersion.status', 'frozen')
                ->has('admittedEntries', 2)
                ->has('heldEntries', 4)
                ->has('removedEntries', 0));

        $this->actingAs($rollOfficer)
            ->get("/staff/elections/{$election->id}/voter-roll?version=2")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/elections/voter-roll')
                ->where('selectedVersion.versionNumber', 2)
                ->where('selectedVersion.isCurrent', true)
                ->where('selectedVersion.status', 'frozen')
                ->has('admittedEntries', 2)
                ->has('heldEntries', 4)
                ->has('removedEntries', 1));

        $eventTypes = ElectionVoterRollEvent::query()
            ->where('election_id', $election->id)
            ->pluck('event_type')
            ->map(static fn (ElectionVoterRollEventType $type): string => $type->value)
            ->all();

        $this->assertContains(ElectionVoterRollEventType::RollVersionCreated->value, $eventTypes);
        $this->assertContains(ElectionVoterRollEventType::EntryAdmitted->value, $eventTypes);
        $this->assertContains(ElectionVoterRollEventType::EntryHeldUnresolved->value, $eventTypes);
        $this->assertContains(ElectionVoterRollEventType::EntryRemoved->value, $eventTypes);
        $this->assertContains(ElectionVoterRollEventType::RollVersionFrozen->value, $eventTypes);
    }

    public function test_unlisted_paid_member_with_cogs_historical_designations_and_shared_secretary_email_remains_strictly_excluded(): void
    {
        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageElectionSetup);
        $operator->grantPermission(Permission::ManageElectionVoterRoll);

        $admittedMember = Member::factory()->create([
            'contact_email' => 'shared.secretary.desk@synthetic.acms.test',
        ]);

        $unlistedPaidMember = Member::factory()->create([
            'contact_email' => 'shared.secretary.desk@synthetic.acms.test',
            'designations' => ['Past President', 'Officer'],
        ]);

        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2026-2027',
            'starts_on' => '2026-06-01',
            'ends_on' => '2027-05-31',
        ]);

        $obligation = Obligation::factory()->create([
            'member_id' => $unlistedPaidMember->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'assigned_by_user_id' => $operator->id,
            'amount_owed' => '2900.00',
            'original_amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $unlistedPaidMember->id,
            'created_by_user_id' => $operator->id,
            'submitted_by_role' => PaymentSubmitterRole::StaffOnBehalf,
            'submitted_amount' => '2900.00',
            'transfer_date' => '2026-09-15',
            'status' => PaymentSubmissionStatus::Confirmed,
        ]);

        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);

        $attempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'attempt_number' => 1,
            'is_current' => true,
            'submitted_by_user_id' => $operator->id,
            'submitted_by_role' => PaymentSubmitterRole::StaffOnBehalf,
            'submitted_amount' => '2900.00',
            'transfer_date' => '2026-09-15',
            'submitted_at' => CarbonImmutable::parse('2026-09-15T06:00:00Z'),
            'decision' => PaymentReviewDecision::Approved,
            'decided_by_user_id' => $operator->id,
            'decided_at' => CarbonImmutable::parse('2026-09-16T06:00:00Z'),
        ]);

        $confirmedPayment = ConfirmedPayment::factory()->create([
            'payment_submission_id' => $submission->id,
            'payment_review_attempt_id' => $attempt->id,
            'member_id' => $unlistedPaidMember->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $operator->id,
            'approved_at' => CarbonImmutable::parse('2026-09-16T06:00:00Z'),
        ]);

        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '2900.00',
        ]);

        $cogsCertificate = CogsCertificate::factory()->create([
            'member_id' => $unlistedPaidMember->id,
            'fiscal_year_id' => $fiscalYear->id,
            'issued_by_user_id' => $operator->id,
        ]);

        CogsCertificateRelease::factory()->create([
            'cogs_certificate_id' => $cogsCertificate->id,
            'released_by_user_id' => $operator->id,
            'released_at' => CarbonImmutable::parse('2026-09-20T06:00:00Z'),
        ]);

        $localElection = Election::factory()->create([
            'election_code' => 'SYN-2027-LOCAL-NONINF',
            'voting_opens_at' => CarbonImmutable::parse('2027-03-14 08:00:00', 'Asia/Manila')->utc(),
            'voting_closes_at' => CarbonImmutable::parse('2027-03-14 17:00:00', 'Asia/Manila')->utc(),
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $nationalElection = Election::factory()->create([
            'election_code' => 'SYN-2027-NATIONAL-NONINF',
            'voting_opens_at' => CarbonImmutable::parse('2027-03-14 08:00:00', 'Asia/Manila')->utc(),
            'voting_closes_at' => CarbonImmutable::parse('2027-03-14 17:00:00', 'Asia/Manila')->utc(),
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $this->actingAs($operator)
            ->post("/staff/elections/{$localElection->id}/voter-roll/versions", [
                'list_source' => 'Synthetic Local COMELEC Certified Roll v1',
                'authority_reference' => 'SYN-LCOM-NONINF-V1',
            ])
            ->assertRedirect();

        $draftV1 = ElectionVoterRollVersion::query()
            ->where('election_id', $localElection->id)
            ->firstOrFail();

        $this->actingAs($operator)
            ->post("/staff/elections/{$localElection->id}/voter-roll/versions/{$draftV1->id}/entries", [
                'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
                'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList->value,
                'member_id' => $admittedMember->id,
                'source_reference' => 'SYN-NONINF-01',
                'authority_reference' => 'SYN-LCOM-NONINF-V1',
                'contact_channel_status' => ElectionVoterContactChannelStatus::SecretaryManaged->value,
            ])
            ->assertRedirect();

        $lookup = app(ElectionVoterRollEligibilityLookup::class);

        $this->assertFalse($lookup->isMemberEligibleOnCurrentRoll($localElection, $admittedMember));
        $this->assertFalse($lookup->isMemberEligibleOnCurrentRoll($localElection, $unlistedPaidMember));

        $this->actingAs($operator)
            ->post("/staff/elections/{$localElection->id}/voter-roll/versions/{$draftV1->id}/freeze", [])
            ->assertRedirect();

        $admittedEvaluation = $lookup->evaluateMember($localElection, $admittedMember);
        $this->assertTrue($admittedEvaluation['eligible']);
        $this->assertFalse($admittedEvaluation['liveVotingEnabled']);
        $this->assertSame('GATE-01', $admittedEvaluation['holdReference']);
        $this->assertSame(1, $admittedEvaluation['currentVersionNumber']);

        $unlistedEvaluation = $lookup->evaluateMember($localElection, $unlistedPaidMember);
        $this->assertFalse($unlistedEvaluation['eligible']);
        $this->assertFalse($unlistedEvaluation['liveVotingEnabled']);
        $this->assertSame('GATE-01', $unlistedEvaluation['holdReference']);
        $this->assertSame(1, $unlistedEvaluation['currentVersionNumber']);
        $this->assertNull($unlistedEvaluation['entryStatus']);

        $this->assertFalse($lookup->isMemberEligibleOnCurrentRoll($nationalElection, $admittedMember));
    }
}
