<?php

namespace Tests\Feature;

use App\Actions\Elections\AddElectionVoterRollEntry;
use App\Actions\Elections\ConfirmPrivateBallot;
use App\Actions\Elections\CreateElectionVoterRollVersion;
use App\Actions\Elections\FreezeElectionVoterRollVersion;
use App\Enums\ElectionCandidateStatus;
use App\Enums\ElectionCertificationHoldStatus;
use App\Enums\ElectionCertificationHoldType;
use App\Enums\ElectionPreparationStatus;
use App\Enums\ElectionVoterContactChannelStatus;
use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\ElectionVotingStatus;
use App\Enums\Permission;
use App\Models\CertifiedElectionResult;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionCertificationHold;
use App\Models\ElectionPosition;
use App\Models\ElectionVoterRollVersion;
use App\Models\Member;
use App\Models\User;
use App\Support\Elections\ElectionCertificationSnapshotBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffElectionCertificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('acms.elections.synthetic_ballot_rehearsal_enabled', true);
        config()->set('acms.elections.synthetic_ballot_allowed_environments', ['testing']);
    }

    public function test_certification_endpoints_enforce_strict_privilege_separation_and_block_unauthenticated_access(): void
    {
        $setupOperator = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionSetup]);
        $rollOfficer = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionVoterRoll]);
        $observer = $this->createUserWithPermissions([Permission::ViewElections]);
        $participationOfficer = $this->createUserWithPermissions([Permission::ViewElectionParticipation]);
        $countsOfficer = $this->createUserWithPermissions([Permission::ViewElectionCounts]);
        $interimCountsOfficer = $this->createUserWithPermissions([Permission::ViewElectionCounts, Permission::ViewElectionInterimCounts]);
        $certifier = $this->createUserWithPermissions([Permission::CertifyElectionResults]);
        $financeStaff = $this->createUserWithPermissions([Permission::ViewFinancialReports]);
        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        [$election] = $this->createClosedElectionWithBallots($setupOperator, $rollOfficer, tied: false);

        $showUrl = route('staff.elections.certification.show', ['election' => $election->id]);
        $certifyUrl = route('staff.elections.certification.store', ['election' => $election->id]);
        $holdUrl = route('staff.elections.certification.holds.store', ['election' => $election->id]);

        $this->get($showUrl)->assertRedirect(route('login'));

        foreach ([$setupOperator, $rollOfficer, $observer, $participationOfficer, $countsOfficer, $interimCountsOfficer, $financeStaff, $memberUser, $outsider] as $denied) {
            $this->actingAs($denied)->get($showUrl)->assertForbidden();
            $this->actingAs($denied)->post($certifyUrl, [
                'authority_reference' => 'SYN-UNAUTH-CERT',
            ])->assertForbidden();
            $this->actingAs($denied)->post($holdUrl, [
                'hold_type' => ElectionCertificationHoldType::Protest->value,
                'title' => 'Unauthorized hold',
                'summary' => 'Should be rejected.',
                'authority_reference' => 'SYN-UNAUTH-HOLD',
            ])->assertForbidden();
        }

        $this->assertSame(0, CertifiedElectionResult::query()->where('election_id', $election->id)->count());
        $this->assertSame(0, ElectionCertificationHold::query()->where('election_id', $election->id)->count());

        $this->actingAs($certifier)->get($showUrl)->assertOk();
        $this->actingAs($certifier)->get(route('staff.elections.voter-roll.show', ['election' => $election->id]))->assertForbidden();
        $this->actingAs($certifier)->get(route('staff.elections.participation.show', ['election' => $election->id]))->assertForbidden();
        $this->actingAs($certifier)->get(route('staff.elections.counts.show', ['election' => $election->id]))->assertForbidden();
        $this->actingAs($certifier)->get(route('staff.elections.counts.filing', ['election' => $election->id]))->assertForbidden();
    }

    public function test_certification_endpoints_return_403_for_unauthorized_actors_on_nonexistent_ids_while_certifiers_receive_404(): void
    {
        $setupOperator = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionSetup]);
        $countsOfficer = $this->createUserWithPermissions([Permission::ViewElectionCounts]);
        $certifier = $this->createUserWithPermissions([Permission::CertifyElectionResults]);
        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $showUrl = route('staff.elections.certification.show', ['election' => 999999]);
        $certifyUrl = route('staff.elections.certification.store', ['election' => 999999]);
        $openHoldUrl = route('staff.elections.certification.holds.store', ['election' => 999999]);
        $resolveHoldUrl = route('staff.elections.certification.holds.resolve', ['election' => 999999, 'hold' => 999999]);
        $supersedeUrl = route('staff.elections.certification.supersede', ['election' => 999999, 'certifiedResult' => 999999]);
        $handoffUrl = route('staff.elections.certification.handoff', ['election' => 999999, 'certifiedResult' => 999999]);

        foreach ([$setupOperator, $countsOfficer, $memberUser, $outsider] as $denied) {
            $this->actingAs($denied)->get($showUrl)->assertForbidden();
            $this->actingAs($denied)->post($certifyUrl, [
                'authority_reference' => 'SYN-UNAUTH-403',
            ])->assertForbidden();
            $this->actingAs($denied)->post($openHoldUrl, [
                'hold_type' => ElectionCertificationHoldType::Protest->value,
                'title' => 'Unauthorized hold',
                'summary' => 'Should be forbidden before lookup.',
                'authority_reference' => 'SYN-UNAUTH-HOLD-403',
            ])->assertForbidden();
            $this->actingAs($denied)->post($resolveHoldUrl, [
                'adjudication_authority_reference' => 'SYN-UNAUTH-RESOLVE-403',
                'adjudication_disposition' => 'Should be forbidden before lookup.',
            ])->assertForbidden();
            $this->actingAs($denied)->post($supersedeUrl, [
                'authority_reference' => 'SYN-UNAUTH-SUP-403',
                'supersession_authority_reference' => 'SYN-UNAUTH-SUP-REF',
                'supersession_reason' => 'Should be forbidden before lookup.',
            ])->assertForbidden();
            $this->actingAs($denied)->get($handoffUrl)->assertForbidden();
        }

        $this->actingAs($certifier)->get($showUrl)->assertNotFound();
        $this->actingAs($certifier)->post($certifyUrl, [
            'authority_reference' => 'SYN-CERT-404',
        ])->assertNotFound();
        $this->actingAs($certifier)->post($openHoldUrl, [
            'hold_type' => ElectionCertificationHoldType::Protest->value,
            'title' => 'Hold for nonexistent election',
            'summary' => 'Authorized certifier receives 404.',
            'authority_reference' => 'SYN-HOLD-404',
        ])->assertNotFound();
        $this->actingAs($certifier)->post($resolveHoldUrl, [
            'adjudication_authority_reference' => 'SYN-RESOLVE-404',
            'adjudication_disposition' => 'Authorized certifier receives 404.',
        ])->assertNotFound();
        $this->actingAs($certifier)->post($supersedeUrl, [
            'authority_reference' => 'SYN-SUP-404',
            'supersession_authority_reference' => 'SYN-SUP-REF-404',
            'supersession_reason' => 'Authorized certifier receives 404.',
        ])->assertNotFound();
        $this->actingAs($certifier)->get($handoffUrl)->assertNotFound();
    }

    public function test_premature_certification_is_denied_before_close_in_draft_or_without_frozen_roll_and_suppresses_live_tallies(): void
    {
        $setupOperator = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionSetup]);
        $rollOfficer = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionVoterRoll]);
        $certifier = $this->createUserWithPermissions([Permission::CertifyElectionResults]);

        $memberA = Member::factory()->create(['first_name' => 'Elena', 'last_name' => 'Santos']);
        $memberAUser = User::factory()->forMember($memberA)->create();
        $now = CarbonImmutable::now('UTC');

        $openElection = Election::factory()->create([
            'preparation_status' => ElectionPreparationStatus::Prepared,
            'voting_status' => ElectionVotingStatus::Disabled,
            'is_synthetic_rehearsal' => true,
            'ballot_min_selections' => 1,
            'ballot_max_selections' => 5,
            'voting_opens_at' => $now->subHour(),
            'voting_closes_at' => $now->addHours(2),
            'prepared_at' => $now->subHours(2),
            'prepared_by_user_id' => $setupOperator->id,
            'created_by_user_id' => $setupOperator->id,
            'updated_by_user_id' => $setupOperator->id,
        ]);

        $position = ElectionPosition::factory()->create([
            'election_id' => $openElection->id,
            'title' => 'President',
            'seat_count' => 1,
            'is_active' => true,
            'created_by_user_id' => $setupOperator->id,
            'updated_by_user_id' => $setupOperator->id,
        ]);

        $candidate = ElectionCandidate::factory()->create([
            'election_id' => $openElection->id,
            'election_position_id' => $position->id,
            'display_name' => 'Dr. Secret Preclose Candidate',
            'candidate_code' => 'SYN-PRE-01',
            'status' => ElectionCandidateStatus::Active,
            'created_by_user_id' => $setupOperator->id,
            'updated_by_user_id' => $setupOperator->id,
        ]);

        $this->createAndFreezeRollVersion($rollOfficer, $openElection, [$memberA], 'SYN-PRE-ROLL');

        app(ConfirmPrivateBallot::class)->execute(
            actor: $memberAUser,
            election: $openElection,
            candidateIds: [$candidate->id],
            idempotencyKey: 'syn-e5-preclose-ballot',
        );

        $showResponse = $this->actingAs($certifier)
            ->get(route('staff.elections.certification.show', ['election' => $openElection->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/elections/certification')
                ->where('window.isClosed', false)
                ->where('readiness.canCertifyInitial', false)
                ->where('preview', null)
            );

        $payload = json_encode($showResponse->viewData('page'));
        $this->assertIsString($payload);
        $this->assertStringNotContainsString('Dr. Secret Preclose Candidate', $payload);
        $this->assertStringNotContainsString('SYN-PRE-01', $payload);
        $this->assertStringNotContainsString('Elena', $payload);

        $this->actingAs($certifier)
            ->post(route('staff.elections.certification.store', ['election' => $openElection->id]), [
                'authority_reference' => 'SYN-COMELEC-PREMATURE-01',
                'idempotency_key' => 'syn-premature-1',
            ])
            ->assertSessionHasErrors('certification');

        $this->assertSame(0, CertifiedElectionResult::query()->where('election_id', $openElection->id)->count());

        $draftClosedElection = Election::factory()->create([
            'preparation_status' => ElectionPreparationStatus::Draft,
            'voting_opens_at' => $now->subHours(3),
            'voting_closes_at' => $now->subMinute(),
            'created_by_user_id' => $setupOperator->id,
            'updated_by_user_id' => $setupOperator->id,
        ]);
        $this->createAndFreezeRollVersion($rollOfficer, $draftClosedElection, [$memberA], 'SYN-DRAFT-ROLL');

        $this->actingAs($certifier)
            ->post(route('staff.elections.certification.store', ['election' => $draftClosedElection->id]), [
                'authority_reference' => 'SYN-COMELEC-DRAFT-01',
            ])
            ->assertSessionHasErrors('certification');

        $noRollClosedElection = Election::factory()->create([
            'preparation_status' => ElectionPreparationStatus::Prepared,
            'voting_opens_at' => $now->subHours(3),
            'voting_closes_at' => $now->subMinute(),
            'prepared_at' => $now->subHours(4),
            'prepared_by_user_id' => $setupOperator->id,
            'created_by_user_id' => $setupOperator->id,
            'updated_by_user_id' => $setupOperator->id,
        ]);

        $this->actingAs($certifier)
            ->post(route('staff.elections.certification.store', ['election' => $noRollClosedElection->id]), [
                'authority_reference' => 'SYN-COMELEC-NOROLL-01',
            ])
            ->assertSessionHasErrors('certification');

        $this->assertSame(0, CertifiedElectionResult::query()->count());
    }

    public function test_unresolved_seat_boundary_tie_and_open_protest_hold_block_certification_until_adjudicated(): void
    {
        $setupOperator = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionSetup]);
        $rollOfficer = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionVoterRoll]);
        $certifier = $this->createUserWithPermissions([Permission::CertifyElectionResults]);

        [$election, $position] = $this->createClosedElectionWithBallots($setupOperator, $rollOfficer, tied: true);

        $this->actingAs($certifier)
            ->get(route('staff.elections.certification.show', ['election' => $election->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('readiness.canCertifyInitial', false)
                ->has('preview.detectedTies', 1)
                ->where('preview.detectedTies.0.positionId', (string) $position->id)
                ->where('preview.detectedTies.0.tiedCutoffVoteCount', 1)
                ->where('preview.detectedTies.0.isAdjudicated', false)
            );

        $this->actingAs($certifier)
            ->post(route('staff.elections.certification.store', ['election' => $election->id]), [
                'authority_reference' => 'SYN-COMELEC-TIED-ATTEMPT',
                'idempotency_key' => 'syn-tied-1',
            ])
            ->assertSessionHasErrors('certification');

        $this->assertSame(0, CertifiedElectionResult::query()->where('election_id', $election->id)->count());

        $this->actingAs($certifier)
            ->post(route('staff.elections.certification.holds.store', ['election' => $election->id]), [
                'hold_type' => ElectionCertificationHoldType::UnresolvedTie->value,
                'election_position_id' => $position->id,
                'title' => 'President 1-1 seat-boundary tie docket',
                'summary' => 'Candidates Alpha and Beta tied at 1 vote each for 1 President seat.',
                'authority_reference' => 'SYN-COMELEC-TIE-DOCKET-01',
            ])
            ->assertRedirect(route('staff.elections.certification.show', ['election' => $election->id]));

        $tieHold = ElectionCertificationHold::query()
            ->where('election_id', $election->id)
            ->where('hold_type', ElectionCertificationHoldType::UnresolvedTie->value)
            ->firstOrFail();

        $this->actingAs($certifier)
            ->post(route('staff.elections.certification.holds.store', ['election' => $election->id]), [
                'hold_type' => ElectionCertificationHoldType::Protest->value,
                'election_position_id' => $position->id,
                'title' => 'Formal vote-count protest docket',
                'summary' => 'External protest lodged pending COMELEC adjudication under GATE-01.',
                'authority_reference' => 'SYN-COMELEC-PROTEST-01',
            ])
            ->assertRedirect(route('staff.elections.certification.show', ['election' => $election->id]));

        $protestHold = ElectionCertificationHold::query()
            ->where('election_id', $election->id)
            ->where('hold_type', ElectionCertificationHoldType::Protest->value)
            ->firstOrFail();

        $this->actingAs($certifier)
            ->post(route('staff.elections.certification.holds.resolve', [
                'election' => $election->id,
                'hold' => $tieHold->id,
            ]), [
                'adjudication_authority_reference' => 'SYN-COMELEC-RES-TIE-01',
                'adjudication_disposition' => 'External COMELEC tie-break resolution recorded under GATE-01.',
            ])
            ->assertRedirect(route('staff.elections.certification.show', ['election' => $election->id]));

        $this->actingAs($certifier)
            ->post(route('staff.elections.certification.store', ['election' => $election->id]), [
                'authority_reference' => 'SYN-COMELEC-STILL-PROTESTED',
            ])
            ->assertSessionHasErrors('certification');

        $this->assertSame(0, CertifiedElectionResult::query()->where('election_id', $election->id)->count());

        $this->actingAs($certifier)
            ->post(route('staff.elections.certification.holds.resolve', [
                'election' => $election->id,
                'hold' => $protestHold->id,
            ]), [
                'adjudication_authority_reference' => 'SYN-COMELEC-RES-PROTEST-01',
                'adjudication_disposition' => 'Protest dismissed after official COMELEC canvass verification.',
            ])
            ->assertRedirect(route('staff.elections.certification.show', ['election' => $election->id]));

        $this->actingAs($certifier)
            ->post(route('staff.elections.certification.store', ['election' => $election->id]), [
                'authority_reference' => 'SYN-COMELEC-CERT-ADJUDICATED-01',
                'certification_notes' => 'Certified after external COMELEC tie and protest adjudication.',
                'idempotency_key' => 'syn-adjudicated-cert-1',
            ])
            ->assertRedirect(route('staff.elections.certification.show', ['election' => $election->id]));

        $certified = CertifiedElectionResult::query()->where('election_id', $election->id)->firstOrFail();
        $this->assertSame(1, $certified->version_number);
        $this->assertTrue($certified->is_current);
        $this->assertTrue(app(ElectionCertificationSnapshotBuilder::class)->verifyIntegrity($certified));
        $this->assertCount(2, $certified->adjudication_snapshot['resolved_holds']);
        $this->assertSame(ElectionCertificationHoldStatus::Resolved, $tieHold->fresh()?->status);
    }

    public function test_certification_captures_frozen_snapshot_handles_idempotent_replay_rejects_duplicate_and_discloses_no_ballot_links(): void
    {
        $setupOperator = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionSetup]);
        $rollOfficer = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionVoterRoll]);
        $certifier = $this->createUserWithPermissions([Permission::CertifyElectionResults]);

        [$election, , $receiptReferences] = $this->createClosedElectionWithBallots($setupOperator, $rollOfficer, tied: false);

        $this->actingAs($certifier)
            ->post(route('staff.elections.certification.store', ['election' => $election->id]), [
                'authority_reference' => 'SYN-COMELEC-CERT-2027-V1',
                'certification_notes' => 'Official canvass certified by COMELEC Chair.',
                'idempotency_key' => 'syn-cert-key-v1',
            ])
            ->assertRedirect(route('staff.elections.certification.show', ['election' => $election->id]));

        $v1 = CertifiedElectionResult::query()->where('election_id', $election->id)->firstOrFail();
        $this->assertSame(1, $v1->version_number);
        $this->assertTrue($v1->is_current);
        $this->assertSame('SYN-COMELEC-CERT-2027-V1', $v1->authority_reference);
        $this->assertSame(2, $v1->turnout_basis_snapshot['accepted_ballots_count']);
        $this->assertSame(2, $v1->turnout_basis_snapshot['admitted_denominator_count']);
        $this->assertSame('100.00%', $v1->turnout_basis_snapshot['turnout_percent_display']);
        $this->assertSame(1, $v1->turnout_basis_snapshot['abstention_ballots_count']);
        $this->assertTrue(app(ElectionCertificationSnapshotBuilder::class)->verifyIntegrity($v1));

        $this->actingAs($certifier)
            ->post(route('staff.elections.certification.store', ['election' => $election->id]), [
                'authority_reference' => 'SYN-COMELEC-CERT-2027-V1',
                'certification_notes' => 'Official canvass certified by COMELEC Chair.',
                'idempotency_key' => 'syn-cert-key-v1',
            ])
            ->assertRedirect(route('staff.elections.certification.show', ['election' => $election->id]));

        $this->assertSame(1, CertifiedElectionResult::query()->where('election_id', $election->id)->count());

        $this->actingAs($certifier)
            ->post(route('staff.elections.certification.store', ['election' => $election->id]), [
                'authority_reference' => 'SYN-COMELEC-DUPLICATE-ATTEMPT',
                'idempotency_key' => 'syn-cert-key-different',
            ])
            ->assertSessionHasErrors('certification');

        $this->assertSame(1, CertifiedElectionResult::query()->where('election_id', $election->id)->count());

        $showResponse = $this->actingAs($certifier)
            ->get(route('staff.elections.certification.show', ['election' => $election->id]))
            ->assertOk();

        $payload = json_encode($showResponse->viewData('page'));
        $this->assertIsString($payload);
        $this->assertStringContainsString($v1->snapshot_sha256, $payload);
        $this->assertStringNotContainsString('Elena', $payload);
        $this->assertStringNotContainsString('Marco', $payload);
        $this->assertStringNotContainsString('PMA-SYN-5001', $payload);
        $this->assertStringNotContainsString('PMA-SYN-5002', $payload);
        foreach ($receiptReferences as $receipt) {
            $this->assertStringNotContainsString($receipt, $payload);
        }
    }

    public function test_authorized_supersession_links_v2_to_v1_preserves_identical_original_v1_handoff_and_discloses_no_ballot_links(): void
    {
        $setupOperator = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionSetup]);
        $rollOfficer = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionVoterRoll]);
        $certifier = $this->createUserWithPermissions([Permission::CertifyElectionResults]);
        $countsOfficer = $this->createUserWithPermissions([Permission::ViewElectionCounts]);

        [$election, , $receiptReferences] = $this->createClosedElectionWithBallots($setupOperator, $rollOfficer, tied: false);

        $this->actingAs($certifier)
            ->post(route('staff.elections.certification.store', ['election' => $election->id]), [
                'authority_reference' => 'SYN-COMELEC-CERT-V1',
                'certification_notes' => 'Initial official certification v1.',
                'idempotency_key' => 'syn-supersede-flow-v1',
            ])
            ->assertRedirect(route('staff.elections.certification.show', ['election' => $election->id]));

        $v1 = CertifiedElectionResult::query()
            ->where('election_id', $election->id)
            ->where('version_number', 1)
            ->firstOrFail();

        $v1HandoffUrl = route('staff.elections.certification.handoff', [
            'election' => $election->id,
            'certifiedResult' => $v1->id,
        ]);

        auth()->logout();
        $this->get($v1HandoffUrl)->assertRedirect(route('login'));
        $this->actingAs($countsOfficer)->get($v1HandoffUrl)->assertForbidden();

        $v1HandoffBeforeResponse = $this->actingAs($certifier)
            ->get($v1HandoffUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/elections/certification-handoff')
                ->where('certifiedResult.versionNumber', 1)
                ->where('certifiedResult.isCurrent', true)
                ->where('certifiedResult.snapshotSha256', $v1->snapshot_sha256)
                ->where('certifiedResult.integrityVerified', true)
                ->where('certifiedResult.authoritativeRollVersionNumber', 1)
                ->where('certifiedResult.turnoutBasis.admittedDenominatorCount', 2)
                ->where('certifiedResult.turnoutBasis.turnoutPercentDisplay', '100.00%')
            );

        $v1BeforeProps = $v1HandoffBeforeResponse->viewData('page')['props']['certifiedResult'];

        $thirdMember = Member::factory()->create([
            'first_name' => 'Clara',
            'last_name' => 'Mendoza',
            'pma_number' => 'PMA-SYN-5003',
        ]);

        $v2RollDraft = app(CreateElectionVoterRollVersion::class)->execute(
            actor: $rollOfficer,
            election: $election,
            listSource: 'Synthetic Corrected Roll v2',
            authorityReference: 'SYN-ROLL-E5-V2',
            changeSummary: 'Admitted third voter after post-certification audit.',
        );
        app(AddElectionVoterRollEntry::class)->execute(
            actor: $rollOfficer,
            election: $election,
            version: $v2RollDraft,
            entryStatus: ElectionVoterRollEntryStatus::Admitted,
            admissionBasis: ElectionVoterRollAdmissionBasis::NewlyAdmitted,
            memberId: $thirdMember->id,
            legacyIdentityCandidateId: null,
            sourceReference: 'SYN-E5-ROW-3',
            authorityReference: 'SYN-ROLL-E5-V2',
            contactChannelStatus: ElectionVoterContactChannelStatus::MemberVerified,
            changeReason: 'COMELEC approved roll correction.',
        );
        app(FreezeElectionVoterRollVersion::class)->execute(
            actor: $rollOfficer,
            election: $election,
            version: $v2RollDraft,
        );

        $this->actingAs($certifier)
            ->post(route('staff.elections.certification.holds.store', ['election' => $election->id]), [
                'hold_type' => ElectionCertificationHoldType::Protest->value,
                'title' => 'Post-certification roll denominator correction protest',
                'summary' => 'Pending COMELEC order for amended v2 denominator.',
                'authority_reference' => 'SYN-COMELEC-POST-PROTEST-01',
            ])
            ->assertRedirect(route('staff.elections.certification.show', ['election' => $election->id]));

        $postHold = ElectionCertificationHold::query()->where('election_id', $election->id)->firstOrFail();

        $supersedeUrl = route('staff.elections.certification.supersede', [
            'election' => $election->id,
            'certifiedResult' => $v1->id,
        ]);

        $this->actingAs($countsOfficer)
            ->post($supersedeUrl, [
                'authority_reference' => 'SYN-UNAUTH-SUPER',
                'supersession_authority_reference' => 'SYN-UNAUTH-AUTH',
                'supersession_reason' => 'Unauthorized attempt.',
            ])
            ->assertForbidden();

        $this->actingAs($certifier)
            ->post($supersedeUrl, [
                'authority_reference' => 'SYN-COMELEC-CERT-V2',
                'supersession_authority_reference' => 'SYN-COMELEC-ORDER-V2',
                'supersession_reason' => 'Attempt while protest hold still open.',
            ])
            ->assertSessionHasErrors('supersession');

        $this->actingAs($certifier)
            ->post(route('staff.elections.certification.holds.resolve', [
                'election' => $election->id,
                'hold' => $postHold->id,
            ]), [
                'adjudication_authority_reference' => 'SYN-COMELEC-ORDER-V2',
                'adjudication_disposition' => 'Authorized superseding certification v2 using frozen roll v2.',
            ])
            ->assertRedirect(route('staff.elections.certification.show', ['election' => $election->id]));

        $this->actingAs($certifier)
            ->post($supersedeUrl, [
                'authority_reference' => 'SYN-COMELEC-CERT-V2',
                'supersession_authority_reference' => '   ',
                'supersession_reason' => '   ',
            ])
            ->assertSessionHasErrors(['supersession_authority_reference', 'supersession_reason']);

        $this->actingAs($certifier)
            ->post($supersedeUrl, [
                'authority_reference' => 'SYN-COMELEC-CERT-V2',
                'supersession_authority_reference' => 'SYN-COMELEC-ORDER-V2',
                'supersession_reason' => 'Post-adjudication amended turnout denominator on frozen roll v2.',
                'certification_notes' => 'Superseding v1 per COMELEC order SYN-COMELEC-ORDER-V2.',
                'idempotency_key' => 'syn-supersede-flow-v2',
            ])
            ->assertRedirect(route('staff.elections.certification.show', ['election' => $election->id]));

        $this->actingAs($certifier)
            ->post($supersedeUrl, [
                'authority_reference' => 'SYN-COMELEC-CERT-V2',
                'supersession_authority_reference' => 'SYN-COMELEC-ORDER-V2',
                'supersession_reason' => 'Post-adjudication amended turnout denominator on frozen roll v2.',
                'idempotency_key' => 'syn-supersede-flow-v2',
            ])
            ->assertRedirect(route('staff.elections.certification.show', ['election' => $election->id]));

        $this->assertSame(2, CertifiedElectionResult::query()->where('election_id', $election->id)->count());

        $v1Fresh = $v1->fresh();
        $v2 = CertifiedElectionResult::query()
            ->where('election_id', $election->id)
            ->where('version_number', 2)
            ->firstOrFail();

        $this->assertNotNull($v1Fresh);
        $this->assertFalse($v1Fresh->is_current);
        $this->assertSame($v2->id, $v1Fresh->superseded_by_result_id);
        $this->assertTrue($v2->is_current);
        $this->assertSame($v1->id, $v2->supersedes_result_id);
        $this->assertSame($v1->snapshot_sha256, $v1Fresh->snapshot_sha256);
        $this->assertSame($v1->frozen_totals_snapshot, $v1Fresh->frozen_totals_snapshot);
        $this->assertSame($v1->turnout_basis_snapshot, $v1Fresh->turnout_basis_snapshot);
        $this->assertSame($v1->authoritative_roll_version_id, $v1Fresh->authoritative_roll_version_id);
        $this->assertTrue(app(ElectionCertificationSnapshotBuilder::class)->verifyIntegrity($v1Fresh));
        $this->assertTrue(app(ElectionCertificationSnapshotBuilder::class)->verifyIntegrity($v2));

        $v1HandoffAfterResponse = $this->actingAs($certifier)
            ->get($v1HandoffUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/elections/certification-handoff')
                ->where('certifiedResult.versionNumber', 1)
                ->where('certifiedResult.isCurrent', false)
                ->where('certifiedResult.supersededByVersionNumber', 2)
                ->where('certifiedResult.snapshotSha256', $v1->snapshot_sha256)
                ->where('certifiedResult.integrityVerified', true)
            );

        $v1AfterProps = $v1HandoffAfterResponse->viewData('page')['props']['certifiedResult'];
        $this->assertSame($v1BeforeProps['snapshotSha256'], $v1AfterProps['snapshotSha256']);
        $this->assertSame($v1BeforeProps['turnoutBasis'], $v1AfterProps['turnoutBasis']);
        $this->assertSame($v1BeforeProps['positions'], $v1AfterProps['positions']);
        $this->assertSame($v1BeforeProps['authorityReference'], $v1AfterProps['authorityReference']);
        $this->assertSame($v1BeforeProps['certificationDateLocal'], $v1AfterProps['certificationDateLocal']);
        $this->assertSame($v1BeforeProps['authoritativeRollVersionId'], $v1AfterProps['authoritativeRollVersionId']);

        $v2HandoffResponse = $this->actingAs($certifier)
            ->get(route('staff.elections.certification.handoff', [
                'election' => $election->id,
                'certifiedResult' => $v2->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/elections/certification-handoff')
                ->where('certifiedResult.versionNumber', 2)
                ->where('certifiedResult.isCurrent', true)
                ->where('certifiedResult.supersedesVersionNumber', 1)
                ->where('certifiedResult.authoritativeRollVersionNumber', 2)
                ->where('certifiedResult.turnoutBasis.admittedDenominatorCount', 3)
                ->where('certifiedResult.turnoutBasis.turnoutPercentDisplay', '66.67%')
                ->where('certifiedResult.integrityVerified', true)
            );

        foreach ([$v1HandoffAfterResponse, $v2HandoffResponse] as $handoffResponse) {
            $payload = json_encode($handoffResponse->viewData('page'));
            $this->assertIsString($payload);
            $this->assertStringContainsString('GATE-01', $payload);
            $this->assertStringContainsString('external', strtolower($payload));
            $this->assertStringNotContainsString('Elena', $payload);
            $this->assertStringNotContainsString('Marco', $payload);
            $this->assertStringNotContainsString('Clara', $payload);
            $this->assertStringNotContainsString('PMA-SYN-5001', $payload);
            $this->assertStringNotContainsString('PMA-SYN-5002', $payload);
            $this->assertStringNotContainsString('PMA-SYN-5003', $payload);
            foreach ($receiptReferences as $receipt) {
                $this->assertStringNotContainsString($receipt, $payload);
            }
        }
    }

    /**
     * @param  list<Permission>  $permissions
     */
    private function createUserWithPermissions(array $permissions): User
    {
        $user = User::factory()->create(['member_id' => null]);

        foreach ($permissions as $permission) {
            $user->grantPermission($permission);
        }

        return $user;
    }

    /**
     * @param  list<Member>  $admittedMembers
     */
    private function createAndFreezeRollVersion(
        User $rollOfficer,
        Election $election,
        array $admittedMembers,
        string $authorityReference,
    ): ElectionVoterRollVersion {
        $draft = app(CreateElectionVoterRollVersion::class)->execute(
            actor: $rollOfficer,
            election: $election,
            listSource: 'Synthetic COMELEC Roll '.$authorityReference,
            authorityReference: $authorityReference,
            changeSummary: 'Synthetic roll setup for E5 tests.',
        );

        foreach ($admittedMembers as $member) {
            app(AddElectionVoterRollEntry::class)->execute(
                actor: $rollOfficer,
                election: $election,
                version: $draft,
                entryStatus: ElectionVoterRollEntryStatus::Admitted,
                admissionBasis: ElectionVoterRollAdmissionBasis::ApprovedRollList,
                memberId: $member->id,
                legacyIdentityCandidateId: null,
                sourceReference: 'SYN-E5-ROW-'.$member->id,
                authorityReference: $authorityReference,
                contactChannelStatus: ElectionVoterContactChannelStatus::MemberVerified,
            );
        }

        return app(FreezeElectionVoterRollVersion::class)->execute(
            actor: $rollOfficer,
            election: $election,
            version: $draft,
        );
    }

    /**
     * @return array{0: Election, 1: ElectionPosition, 2: list<string>}
     */
    private function createClosedElectionWithBallots(
        User $setupOperator,
        User $rollOfficer,
        bool $tied,
    ): array {
        $now = CarbonImmutable::now('UTC');

        $memberA = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SYN-5001',
        ]);
        $memberAUser = User::factory()->forMember($memberA)->create();

        $memberB = Member::factory()->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
            'pma_number' => 'PMA-SYN-5002',
        ]);
        $memberBUser = User::factory()->forMember($memberB)->create();

        $election = Election::factory()->create([
            'preparation_status' => ElectionPreparationStatus::Prepared,
            'voting_status' => ElectionVotingStatus::Disabled,
            'is_synthetic_rehearsal' => true,
            'ballot_min_selections' => 0,
            'ballot_max_selections' => 5,
            'voting_opens_at' => $now->subHours(2),
            'voting_closes_at' => $now->addHours(2),
            'prepared_at' => $now->subHours(3),
            'prepared_by_user_id' => $setupOperator->id,
            'created_by_user_id' => $setupOperator->id,
            'updated_by_user_id' => $setupOperator->id,
        ]);

        $position = ElectionPosition::factory()->create([
            'election_id' => $election->id,
            'title' => 'President',
            'seat_count' => 1,
            'sort_order' => 1,
            'is_active' => true,
            'created_by_user_id' => $setupOperator->id,
            'updated_by_user_id' => $setupOperator->id,
        ]);

        $candAlpha = ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'election_position_id' => $position->id,
            'display_name' => 'Dr. Nominee Alpha',
            'candidate_code' => 'SYN-ALPHA-01',
            'status' => ElectionCandidateStatus::Active,
            'sort_order' => 1,
            'created_by_user_id' => $setupOperator->id,
            'updated_by_user_id' => $setupOperator->id,
        ]);

        $candBeta = ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'election_position_id' => $position->id,
            'display_name' => 'Dr. Nominee Beta',
            'candidate_code' => 'SYN-BETA-02',
            'status' => ElectionCandidateStatus::Active,
            'sort_order' => 2,
            'created_by_user_id' => $setupOperator->id,
            'updated_by_user_id' => $setupOperator->id,
        ]);

        $this->createAndFreezeRollVersion($rollOfficer, $election, [$memberA, $memberB], 'SYN-ROLL-E5-V1');

        $receipts = [];

        $firstBallot = app(ConfirmPrivateBallot::class)->execute(
            actor: $memberAUser,
            election: $election,
            candidateIds: [$candAlpha->id],
            idempotencyKey: 'syn-e5-ballot-a-'.($tied ? 'tied' : 'clear'),
        );
        $receipts[] = $firstBallot->participation->receipt_reference;

        $secondBallot = app(ConfirmPrivateBallot::class)->execute(
            actor: $memberBUser,
            election: $election,
            candidateIds: $tied ? [$candBeta->id] : [],
            idempotencyKey: 'syn-e5-ballot-b-'.($tied ? 'tied' : 'clear'),
        );
        $receipts[] = $secondBallot->participation->receipt_reference;

        $election->update([
            'voting_opens_at' => $now->subHours(4),
            'voting_closes_at' => $now->subMinute(),
        ]);

        return [$election->fresh() ?? $election, $position, $receipts];
    }
}
