<?php

namespace Tests\Feature;

use App\Actions\Elections\ReplaceElectionCandidate;
use App\Enums\ElectionCandidateStatus;
use App\Enums\ElectionPreparationStatus;
use App\Enums\ElectionSetupEventType;
use App\Enums\ElectionVotingStatus;
use App\Enums\Permission;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\ElectionSetupEvent;
use App\Models\Member;
use App\Models\User;
use App\Support\Elections\ElectionLiveVotingGuard;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffElectionSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_election_permissions_home_precedence_inertia_flags_and_live_voting_guard(): void
    {
        $this->assertSame('elections.view', Permission::ViewElections->value);
        $this->assertSame('elections.setup.manage', Permission::ManageElectionSetup->value);

        $viewer = User::factory()->create(['member_id' => null]);
        $viewer->grantPermission(Permission::ViewElections);
        $this->assertSame('staff.elections.index', $viewer->permittedHomeRouteName());
        $this->assertSame('Elections', $viewer->permittedHomeLabel());

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageElectionSetup);
        $this->assertSame('staff.elections.index', $operator->permittedHomeRouteName());
        $this->assertSame('Elections', $operator->permittedHomeLabel());

        $request = Request::create('/staff/elections');
        $request->setUserResolver(static fn (): User => $operator);
        $shared = app(HandleInertiaRequests::class)->share($request);

        $this->assertFalse($shared['auth']['account']['canViewElections']);
        $this->assertTrue($shared['auth']['account']['canManageElectionSetup']);

        $election = Election::factory()->create([
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $this->assertFalse(Gate::forUser($operator)->allows('openVoting', $election));
        $this->assertFalse(app(ElectionLiveVotingGuard::class)->isLiveVotingEnabled());
    }

    public function test_enforces_authorization_matrix_and_preserves_state_on_denied_edits(): void
    {
        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ViewElections);
        $operator->grantPermission(Permission::ManageElectionSetup);

        $viewer = User::factory()->create(['member_id' => null]);
        $viewer->grantPermission(Permission::ViewElections);

        $reportsStaff = User::factory()->create(['member_id' => null]);
        $reportsStaff->grantPermission(Permission::ViewFinancialReports);

        $member = Member::factory()->create();
        $memberUser = User::factory()->create(['member_id' => $member->id]);
        $outsider = User::factory()->create(['member_id' => null]);

        $election = Election::factory()->create([
            'election_code' => 'SYN-2027-AUTH',
            'title' => 'Original Authorized Title',
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $position = ElectionPosition::factory()->create([
            'election_id' => $election->id,
            'title' => 'President',
            'seat_count' => 1,
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $candidate = ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'election_position_id' => $position->id,
            'display_name' => 'Dr. Original Candidate',
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $this->get('/staff/elections')->assertRedirect('/login');

        foreach ([$reportsStaff, $memberUser, $outsider] as $unauthorizedUser) {
            $this->actingAs($unauthorizedUser)->get('/staff/elections')->assertForbidden();
            $this->actingAs($unauthorizedUser)->get('/staff/elections/create')->assertForbidden();
            $this->actingAs($unauthorizedUser)->get("/staff/elections/{$election->id}")->assertForbidden();
            $this->actingAs($unauthorizedUser)->get('/staff/elections/999999')->assertForbidden();
            $this->actingAs($unauthorizedUser)->post('/staff/elections', [])->assertForbidden();
            $this->actingAs($unauthorizedUser)->patch("/staff/elections/{$election->id}", [])->assertForbidden();
            $this->actingAs($unauthorizedUser)->post("/staff/elections/{$election->id}/positions", [])->assertForbidden();
            $this->actingAs($unauthorizedUser)->post("/staff/elections/{$election->id}/candidates", [])->assertForbidden();
            $this->actingAs($unauthorizedUser)->post("/staff/elections/{$election->id}/candidates/{$candidate->id}/replace", [])->assertForbidden();
            $this->actingAs($unauthorizedUser)->post("/staff/elections/{$election->id}/candidates/{$candidate->id}/withdraw", [])->assertForbidden();
            $this->actingAs($unauthorizedUser)->post("/staff/elections/{$election->id}/prepare", [])->assertForbidden();
        }

        $this->actingAs($viewer)
            ->get('/staff/elections')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/elections/index')
                ->has('elections', 1)
            );

        $this->actingAs($viewer)
            ->get("/staff/elections/{$election->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/elections/show')
                ->where('election.electionCode', 'SYN-2027-AUTH')
                ->where('canManageSetup', false)
                ->where('memberOptions', [])
            );

        $this->actingAs($viewer)->get('/staff/elections/create')->assertForbidden();
        $this->actingAs($viewer)->post('/staff/elections', [
            'election_code' => 'SYN-2027-UNAUTHORIZED',
            'title' => 'Should Not Persist',
            'authority_source' => 'Unauthorized',
            'authority_reference' => 'UNAUTH-01',
            'voting_opens_at' => '2027-03-14T08:00',
            'voting_closes_at' => '2027-03-14T17:00',
        ])->assertForbidden();

        $this->actingAs($viewer)->patch("/staff/elections/{$election->id}", [
            'election_code' => 'SYN-2027-AUTH',
            'title' => 'Unauthorized Edit Attempt',
            'authority_source' => 'Synthetic Authority',
            'authority_reference' => 'SYN-AUTH-EDIT',
            'voting_opens_at' => '2027-03-14T08:00',
            'voting_closes_at' => '2027-03-14T17:00',
            'change_reason' => 'Viewer attempting unauthorized edit.',
        ])->assertForbidden();

        $this->actingAs($viewer)->post("/staff/elections/{$election->id}/positions", [
            'title' => 'Unauthorized Position',
            'seat_count' => 2,
            'authority_reference' => 'UNAUTH-POS',
        ])->assertForbidden();

        $this->actingAs($viewer)->post("/staff/elections/{$election->id}/candidates", [
            'election_position_id' => $position->id,
            'display_name' => 'Dr. Unauthorized Candidate',
            'approval_source' => 'Unauthorized',
            'approval_reference' => 'UNAUTH-CAND',
        ])->assertForbidden();

        $this->actingAs($viewer)->post("/staff/elections/{$election->id}/candidates/{$candidate->id}/replace", [
            'display_name' => 'Dr. Unauthorized Replacement',
            'approval_source' => 'Unauthorized',
            'authority_reference' => 'UNAUTH-REP',
            'change_reason' => 'Viewer attempting unauthorized candidate replacement.',
        ])->assertForbidden();

        $this->actingAs($viewer)->post("/staff/elections/{$election->id}/prepare")->assertForbidden();

        $this->assertDatabaseCount('elections', 1);
        $this->assertSame('Original Authorized Title', $election->fresh()?->title);
        $this->assertSame(ElectionPreparationStatus::Draft, $election->fresh()?->preparation_status);
        $this->assertDatabaseCount('election_positions', 1);
        $this->assertDatabaseCount('election_candidates', 1);
        $this->assertSame(ElectionCandidateStatus::Active, $candidate->fresh()?->status);
    }

    public function test_prepares_two_distinct_elections_sharing_same_year_and_synthetic_date_while_keeping_live_voting_disabled(): void
    {
        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ViewElections);
        $operator->grantPermission(Permission::ManageElectionSetup);

        $memberOne = Member::factory()->create([
            'first_name' => 'Elena',
            'middle_name' => 'Cruz',
            'last_name' => 'Santos',
        ]);
        $memberTwo = Member::factory()->create([
            'first_name' => 'Marco',
            'middle_name' => 'Dizon',
            'last_name' => 'Reyes',
        ]);

        $localResponse = $this->actingAs($operator)->post('/staff/elections', [
            'election_code' => 'SYN-2027-LOCAL',
            'title' => 'Synthetic Chapter Election 2027',
            'scope_label' => 'Synthetic Chapter Ballot',
            'authority_source' => 'Synthetic Local COMELEC Notice 2027-01',
            'authority_reference' => 'SYN-LCOM-RES-2027-01',
            'voting_opens_at' => '2027-03-14T08:00',
            'voting_closes_at' => '2027-03-14T17:00',
            'setup_notes' => 'Synthetic preparation context for March 14, 2027.',
        ]);

        $localElection = Election::query()->where('election_code', 'SYN-2027-LOCAL')->firstOrFail();
        $localResponse->assertRedirect("/staff/elections/{$localElection->id}");

        $nationalResponse = $this->actingAs($operator)->post('/staff/elections', [
            'election_code' => 'SYN-2027-NATIONAL',
            'title' => 'Synthetic National Election 2027',
            'scope_label' => 'Synthetic National Slate',
            'authority_source' => 'Synthetic National Election Circular 2027-02',
            'authority_reference' => 'SYN-NAT-CIR-2027-02',
            'voting_opens_at' => '2027-03-14T08:00',
            'voting_closes_at' => '2027-03-14T17:00',
            'setup_notes' => null,
        ]);

        $nationalElection = Election::query()->where('election_code', 'SYN-2027-NATIONAL')->firstOrFail();
        $nationalResponse->assertRedirect("/staff/elections/{$nationalElection->id}");

        $this->assertNotSame($localElection->id, $nationalElection->id);
        $this->assertSame(2027, $localElection->manilaYear());
        $this->assertSame(2027, $nationalElection->manilaYear());
        $this->assertCount(0, $localElection->positions);
        $this->assertCount(0, $nationalElection->positions);

        $this->actingAs($operator)
            ->post("/staff/elections/{$localElection->id}/prepare")
            ->assertSessionHasErrors('preparation');

        $this->assertSame(ElectionPreparationStatus::Draft, $localElection->fresh()?->preparation_status);

        $this->actingAs($operator)->post("/staff/elections/{$localElection->id}/positions", [
            'title' => 'President',
            'seat_count' => 1,
            'sort_order' => 1,
            'authority_reference' => 'SYN-LCOM-RES-2027-01',
        ])->assertRedirect("/staff/elections/{$localElection->id}");

        $this->actingAs($operator)->post("/staff/elections/{$localElection->id}/positions", [
            'title' => 'Board Member',
            'seat_count' => 3,
            'sort_order' => 2,
            'authority_reference' => 'SYN-LCOM-RES-2027-01',
        ])->assertRedirect("/staff/elections/{$localElection->id}");

        $localPresident = ElectionPosition::query()
            ->where('election_id', $localElection->id)
            ->where('title', 'President')
            ->firstOrFail();
        $localBoard = ElectionPosition::query()
            ->where('election_id', $localElection->id)
            ->where('title', 'Board Member')
            ->firstOrFail();

        $this->actingAs($operator)->post("/staff/elections/{$localElection->id}/candidates", [
            'election_position_id' => $localPresident->id,
            'member_id' => $memberOne->id,
            'display_name' => '',
            'candidate_code' => 'SYN-CAND-L01',
            'sort_order' => 1,
            'approval_source' => 'Synthetic Local COMELEC Certified Slate',
            'approval_reference' => 'SYN-LCOM-SLATE-2027-01',
        ])->assertRedirect("/staff/elections/{$localElection->id}");

        $this->actingAs($operator)
            ->post("/staff/elections/{$localElection->id}/prepare")
            ->assertSessionHasErrors('preparation');

        $this->actingAs($operator)->post("/staff/elections/{$localElection->id}/candidates", [
            'election_position_id' => $localBoard->id,
            'member_id' => $memberTwo->id,
            'display_name' => 'Dr. Marco D. Reyes',
            'candidate_code' => 'SYN-CAND-L02',
            'sort_order' => 1,
            'approval_source' => 'Synthetic Local COMELEC Certified Slate',
            'approval_reference' => 'SYN-LCOM-SLATE-2027-01',
        ])->assertRedirect("/staff/elections/{$localElection->id}");

        $this->actingAs($operator)
            ->post("/staff/elections/{$localElection->id}/prepare")
            ->assertRedirect("/staff/elections/{$localElection->id}");

        $localFresh = $localElection->fresh();
        $this->assertNotNull($localFresh);
        $this->assertSame(ElectionPreparationStatus::Prepared, $localFresh->preparation_status);
        $this->assertSame(ElectionVotingStatus::Disabled, $localFresh->voting_status);
        $this->assertNotNull($localFresh->prepared_at);
        $this->assertSame($operator->id, $localFresh->prepared_by_user_id);

        $this->actingAs($operator)->post("/staff/elections/{$nationalElection->id}/positions", [
            'title' => 'National Governor',
            'seat_count' => 1,
            'sort_order' => 1,
            'authority_reference' => 'SYN-NAT-CIR-2027-02',
        ])->assertRedirect("/staff/elections/{$nationalElection->id}");

        $nationalGov = ElectionPosition::query()
            ->where('election_id', $nationalElection->id)
            ->where('title', 'National Governor')
            ->firstOrFail();

        $this->actingAs($operator)->post("/staff/elections/{$nationalElection->id}/candidates", [
            'election_position_id' => $nationalGov->id,
            'member_id' => null,
            'display_name' => 'Dr. External Synthetic Nominee',
            'candidate_code' => 'SYN-NAT-01',
            'sort_order' => 1,
            'approval_source' => 'Synthetic National Certified List',
            'approval_reference' => 'SYN-NAT-SLATE-2027-02',
        ])->assertRedirect("/staff/elections/{$nationalElection->id}");

        $this->actingAs($operator)
            ->post("/staff/elections/{$nationalElection->id}/prepare")
            ->assertRedirect("/staff/elections/{$nationalElection->id}");

        $nationalFresh = $nationalElection->fresh();
        $this->assertNotNull($nationalFresh);
        $this->assertSame(ElectionPreparationStatus::Prepared, $nationalFresh->preparation_status);
        $this->assertSame(ElectionVotingStatus::Disabled, $nationalFresh->voting_status);

        $this->actingAs($operator)
            ->get('/staff/elections')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/elections/index')
                ->has('elections', 2)
                ->where('liveVotingClearance.enabled', false)
            );
    }

    public function test_rejects_invalid_window_cross_election_candidates_and_unsupported_replacements_without_side_effects(): void
    {
        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ViewElections);
        $operator->grantPermission(Permission::ManageElectionSetup);

        $memberA = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
        ]);
        $memberB = Member::factory()->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
        ]);

        $this->actingAs($operator)->post('/staff/elections', [
            'election_code' => 'SYN-2027-BADWIN',
            'title' => 'Invalid Window Election',
            'authority_source' => 'Synthetic Authority',
            'authority_reference' => 'SYN-BADWIN-01',
            'voting_opens_at' => '2027-03-14T17:00',
            'voting_closes_at' => '2027-03-14T08:00',
        ])->assertSessionHasErrors('voting_closes_at');

        $this->actingAs($operator)->post('/staff/elections', [
            'election_code' => 'SYN-2027-EQWIN',
            'title' => 'Equal Window Election',
            'authority_source' => 'Synthetic Authority',
            'authority_reference' => 'SYN-EQWIN-01',
            'voting_opens_at' => '2027-03-14T08:00',
            'voting_closes_at' => '2027-03-14T08:00',
        ])->assertSessionHasErrors('voting_closes_at');

        $this->assertDatabaseCount('elections', 0);

        $electionA = Election::factory()->create([
            'election_code' => 'SYN-2027-A',
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);
        $electionB = Election::factory()->create([
            'election_code' => 'SYN-2027-B',
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $positionA = ElectionPosition::factory()->create([
            'election_id' => $electionA->id,
            'title' => 'Treasurer',
            'seat_count' => 1,
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);
        $positionB = ElectionPosition::factory()->create([
            'election_id' => $electionB->id,
            'title' => 'Treasurer',
            'seat_count' => 1,
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $candidateA = ElectionCandidate::factory()->create([
            'election_id' => $electionA->id,
            'election_position_id' => $positionA->id,
            'member_id' => $memberA->id,
            'display_name' => $memberA->fullName(),
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $candidateA2 = ElectionCandidate::factory()->create([
            'election_id' => $electionA->id,
            'election_position_id' => $positionA->id,
            'member_id' => $memberB->id,
            'display_name' => $memberB->fullName(),
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $this->actingAs($operator)->post("/staff/elections/{$electionB->id}/candidates", [
            'election_position_id' => $positionA->id,
            'member_id' => $memberA->id,
            'display_name' => $memberA->fullName(),
            'approval_source' => 'Cross Election Source',
            'approval_reference' => 'CROSS-REF-01',
        ])->assertSessionHasErrors('election_position_id');

        $this->assertSame(0, ElectionCandidate::query()->where('election_id', $electionB->id)->count());

        $this->actingAs($operator)->post("/staff/elections/{$electionB->id}/candidates/{$candidateA->id}/replace", [
            'display_name' => 'Dr. Cross Election Replacement',
            'approval_source' => 'Cross Election Source',
            'authority_reference' => 'CROSS-REP-01',
            'change_reason' => 'Attempting to replace Election A candidate from Election B.',
        ])->assertNotFound();

        $this->actingAs($operator)->post("/staff/elections/{$electionB->id}/candidates/{$candidateA->id}/withdraw", [
            'authority_reference' => 'CROSS-WD-01',
            'change_reason' => 'Attempting to withdraw Election A candidate from Election B.',
        ])->assertNotFound();

        $this->actingAs($operator)->patch("/staff/elections/{$electionB->id}/positions/{$positionA->id}", [
            'title' => 'Hijacked Position',
            'seat_count' => 2,
            'sort_order' => 0,
            'authority_reference' => 'CROSS-POS-01',
            'change_reason' => 'Attempting to edit Election A position from Election B.',
        ])->assertNotFound();

        $this->actingAs($operator)->post("/staff/elections/{$electionA->id}/candidates/{$candidateA->id}/replace", [
            'display_name' => 'Dr. Missing Authority Replacement',
            'approval_source' => 'Synthetic Authority',
            'authority_reference' => '',
            'change_reason' => 'Short',
        ])->assertSessionHasErrors(['authority_reference', 'change_reason']);

        $this->actingAs($operator)->post("/staff/elections/{$electionA->id}/candidates/{$candidateA->id}/replace", [
            'member_id' => $memberA->id,
            'display_name' => $memberA->fullName(),
            'approval_source' => 'Synthetic Authority',
            'authority_reference' => 'SYN-SELF-REP',
            'change_reason' => 'Attempting to replace a candidate with the exact same member.',
        ])->assertSessionHasErrors('member_id');

        $this->actingAs($operator)->post("/staff/elections/{$electionA->id}/candidates/{$candidateA->id}/replace", [
            'member_id' => $memberB->id,
            'display_name' => $memberB->fullName(),
            'approval_source' => 'Synthetic Authority',
            'authority_reference' => 'SYN-DUP-REP',
            'change_reason' => 'Attempting to replace with another member already active on this position.',
        ])->assertSessionHasErrors('member_id');

        $this->assertSame(ElectionCandidateStatus::Active, $candidateA->fresh()?->status);
        $this->assertSame(ElectionCandidateStatus::Active, $candidateA2->fresh()?->status);
        $this->assertDatabaseCount('election_candidates', 2);

        $this->actingAs($operator)->post("/staff/elections/{$electionA->id}/positions/{$positionA->id}/deactivate", [
            'authority_reference' => 'SYN-DEACT-01',
            'change_reason' => 'Attempting to deactivate a position that still has active candidates.',
        ])->assertSessionHasErrors('position');

        $this->assertTrue($positionA->fresh()?->is_active);
        $this->assertTrue($positionB->fresh()?->is_active);
    }

    public function test_authorized_replacement_withdrawal_preparation_lock_return_to_draft_and_audit_trail(): void
    {
        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ViewElections);
        $operator->grantPermission(Permission::ManageElectionSetup);

        $memberOriginal = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
        ]);
        $memberReplacement = Member::factory()->create([
            'first_name' => 'Clara',
            'last_name' => 'Mendoza',
        ]);

        $election = Election::factory()->create([
            'election_code' => 'SYN-2027-AUDIT',
            'title' => 'Synthetic Audit Election 2027',
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $position = ElectionPosition::factory()->create([
            'election_id' => $election->id,
            'title' => 'Vice President',
            'seat_count' => 1,
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $originalCandidate = ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'election_position_id' => $position->id,
            'member_id' => $memberOriginal->id,
            'display_name' => $memberOriginal->fullName(),
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $this->actingAs($operator)->post("/staff/elections/{$election->id}/candidates/{$originalCandidate->id}/replace", [
            'member_id' => $memberReplacement->id,
            'display_name' => 'Dr. Clara Mendoza',
            'candidate_code' => 'SYN-REP-01',
            'approval_source' => 'Synthetic COMELEC Substitution Resolution',
            'authority_reference' => 'SYN-COMELEC-SUB-2027-03',
            'change_reason' => 'Original nominee filed voluntary withdrawal; committee certified approved substitute.',
        ])->assertRedirect("/staff/elections/{$election->id}");

        $originalFresh = $originalCandidate->fresh();
        $this->assertNotNull($originalFresh);
        $this->assertSame(ElectionCandidateStatus::Replaced, $originalFresh->status);
        $this->assertNotNull($originalFresh->replaced_by_candidate_id);
        $this->assertSame('SYN-COMELEC-SUB-2027-03', $originalFresh->status_change_authority_reference);

        $replacement = ElectionCandidate::query()->findOrFail($originalFresh->replaced_by_candidate_id);
        $this->assertSame($election->id, $replacement->election_id);
        $this->assertSame($position->id, $replacement->election_position_id);
        $this->assertSame($memberReplacement->id, $replacement->member_id);
        $this->assertSame(ElectionCandidateStatus::Active, $replacement->status);

        $this->actingAs($operator)->post("/staff/elections/{$election->id}/candidates/{$originalCandidate->id}/replace", [
            'display_name' => 'Dr. Double Replace Attempt',
            'approval_source' => 'Synthetic Authority',
            'authority_reference' => 'SYN-DOUBLE-REP',
            'change_reason' => 'Attempting to replace an already replaced candidate.',
        ])->assertSessionHasErrors('candidate');

        $this->actingAs($operator)->post("/staff/elections/{$election->id}/prepare")
            ->assertRedirect("/staff/elections/{$election->id}");

        $this->actingAs($operator)->patch("/staff/elections/{$election->id}", [
            'election_code' => 'SYN-2027-AUDIT',
            'title' => 'Blocked Edit While Prepared',
            'authority_source' => 'Synthetic Authority',
            'authority_reference' => 'SYN-EDIT-PREPARED',
            'voting_opens_at' => '2027-03-14T08:00',
            'voting_closes_at' => '2027-03-14T17:00',
            'change_reason' => 'Attempting to edit while election is marked prepared.',
        ])->assertSessionHasErrors('election');

        $this->actingAs($operator)->post("/staff/elections/{$election->id}/candidates/{$replacement->id}/replace", [
            'display_name' => 'Dr. Blocked Replace While Prepared',
            'approval_source' => 'Synthetic Authority',
            'authority_reference' => 'SYN-REP-PREPARED',
            'change_reason' => 'Attempting to replace candidate while election is prepared.',
        ])->assertSessionHasErrors('election');

        $this->actingAs($operator)->post("/staff/elections/{$election->id}/return-to-draft", [
            'authority_reference' => 'SYN-COMELEC-REOPEN-2027-04',
            'change_reason' => 'Committee approved schedule adjustment and seat count amendment before opening.',
        ])->assertRedirect("/staff/elections/{$election->id}");

        $this->assertSame(ElectionPreparationStatus::Draft, $election->fresh()?->preparation_status);
        $this->assertNull($election->fresh()?->prepared_at);

        $this->actingAs($operator)->patch("/staff/elections/{$election->id}/positions/{$position->id}", [
            'title' => 'Vice President',
            'seat_count' => 2,
            'sort_order' => 1,
            'authority_reference' => 'SYN-COMELEC-AMEND-2027-05',
            'change_reason' => 'Board resolution confirmed two Vice President seats for this election.',
        ])->assertRedirect("/staff/elections/{$election->id}");

        $this->assertSame(2, $position->fresh()?->seat_count);

        $this->actingAs($operator)->post("/staff/elections/{$election->id}/prepare")
            ->assertRedirect("/staff/elections/{$election->id}");

        $eventTypes = ElectionSetupEvent::query()
            ->where('election_id', $election->id)
            ->orderBy('id')
            ->pluck('event_type')
            ->map(static fn (ElectionSetupEventType $type): string => $type->value)
            ->all();

        $this->assertSame([
            ElectionSetupEventType::CandidateReplaced->value,
            ElectionSetupEventType::PreparationCompleted->value,
            ElectionSetupEventType::ReturnedToDraft->value,
            ElectionSetupEventType::PositionUpdated->value,
            ElectionSetupEventType::PreparationCompleted->value,
        ], $eventTypes);

        $this->assertSame(ElectionVotingStatus::Disabled, $election->fresh()?->voting_status);
    }

    public function test_concurrent_or_stale_replacement_against_already_replaced_candidate_is_rejected_cleanly(): void
    {
        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageElectionSetup);

        $election = Election::factory()->create([
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);
        $position = ElectionPosition::factory()->create([
            'election_id' => $election->id,
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);
        $candidate = ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'election_position_id' => $position->id,
            'display_name' => 'Dr. Contested Nominee',
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $staleCopy = ElectionCandidate::query()->findOrFail($candidate->id);

        $action = app(ReplaceElectionCandidate::class);
        $firstReplacement = $action->execute(
            actor: $operator,
            election: $election,
            candidate: $candidate,
            memberId: null,
            displayName: 'Dr. First Approved Substitute',
            candidateCode: 'SYN-SUB-1',
            approvalSource: 'Synthetic COMELEC Order 1',
            authorityReference: 'SYN-SUB-AUTH-1',
            changeReason: 'First authorized replacement recorded for withdrawn nominee.',
        );

        $this->assertSame(ElectionCandidateStatus::Active, $firstReplacement->status);

        try {
            $action->execute(
                actor: $operator,
                election: $election,
                candidate: $staleCopy,
                memberId: null,
                displayName: 'Dr. Second Conflicting Substitute',
                candidateCode: 'SYN-SUB-2',
                approvalSource: 'Synthetic COMELEC Order 2',
                authorityReference: 'SYN-SUB-AUTH-2',
                changeReason: 'Competing replacement attempt using stale candidate state.',
            );
            $this->fail('Expected ValidationException when replacing a candidate already replaced in a competing request.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('candidate', $exception->errors());
        }

        $this->assertDatabaseCount('election_candidates', 2);
        $this->assertSame($firstReplacement->id, $candidate->fresh()?->replaced_by_candidate_id);
    }

    public function test_synthetic_fixture_seeder_provisions_election_operator_and_observer_accounts(): void
    {
        app(SyntheticFixtureSeeder::class)->seed();

        $operator = User::query()->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_OPERATOR_EMAIL)->first();
        $observer = User::query()->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_OBSERVER_EMAIL)->first();

        $this->assertNotNull($operator);
        $this->assertNotNull($observer);
        $this->assertTrue($operator->hasPermission(Permission::ViewElections));
        $this->assertTrue($operator->hasPermission(Permission::ManageElectionSetup));
        $this->assertTrue($observer->hasPermission(Permission::ViewElections));
        $this->assertFalse($observer->hasPermission(Permission::ManageElectionSetup));
    }
}
