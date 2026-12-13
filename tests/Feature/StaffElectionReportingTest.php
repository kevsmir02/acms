<?php

namespace Tests\Feature;

use App\Actions\Elections\AddElectionVoterRollEntry;
use App\Actions\Elections\ConfirmPrivateBallot;
use App\Actions\Elections\CreateElectionVoterRollVersion;
use App\Actions\Elections\FreezeElectionVoterRollVersion;
use App\Actions\Elections\RemoveElectionVoterRollEntry;
use App\Enums\ElectionCandidateStatus;
use App\Enums\ElectionPreparationStatus;
use App\Enums\ElectionVoterContactChannelStatus;
use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\ElectionVoterRollVersionStatus;
use App\Enums\ElectionVotingStatus;
use App\Enums\Permission;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\ElectionVoterRollVersion;
use App\Models\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffElectionReportingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('acms.elections.synthetic_ballot_rehearsal_enabled', true);
        config()->set('acms.elections.synthetic_ballot_allowed_environments', ['testing']);
    }

    public function test_interim_counts_authorization_requires_non_blank_authority_reference_at_database_level(): void
    {
        $election = Election::factory()->create([
            'interim_counts_authorized' => false,
            'interim_counts_authority_reference' => null,
        ]);

        try {
            DB::transaction(static function () use ($election): void {
                DB::table('elections')
                    ->where('id', $election->id)
                    ->update([
                        'interim_counts_authorized' => true,
                        'interim_counts_authority_reference' => null,
                    ]);
            });
            $this->fail('Expected CHECK constraint violation when interim_counts_authorized is true without authority reference.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('elections_interim_counts_authority_reference_check', $exception->getMessage());
        }

        try {
            DB::transaction(static function () use ($election): void {
                DB::table('elections')
                    ->where('id', $election->id)
                    ->update([
                        'interim_counts_authorized' => true,
                        'interim_counts_authority_reference' => '   ',
                    ]);
            });
            $this->fail('Expected CHECK constraint violation for blank interim_counts_authority_reference.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('elections_interim_counts_authority_reference_check', $exception->getMessage());
        }

        DB::table('elections')
            ->where('id', $election->id)
            ->update([
                'interim_counts_authorized' => true,
                'interim_counts_authority_reference' => 'SYN-COMELEC-INTERIM-2027-01',
            ]);

        $election->refresh();
        $this->assertTrue($election->interim_counts_authorized);
        $this->assertSame('SYN-COMELEC-INTERIM-2027-01', $election->interim_counts_authority_reference);
    }

    public function test_participation_report_enforces_strict_privilege_boundaries_and_hides_ballot_selections(): void
    {
        $rollOfficer = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionVoterRoll]);
        $setupOperator = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionSetup]);
        $observer = $this->createUserWithPermissions([Permission::ViewElections]);
        $participationOfficer = $this->createUserWithPermissions([Permission::ViewElectionParticipation]);
        $countsOfficer = $this->createUserWithPermissions([Permission::ViewElectionCounts]);
        $interimCountsOfficer = $this->createUserWithPermissions([Permission::ViewElectionCounts, Permission::ViewElectionInterimCounts]);
        $certifier = $this->createUserWithPermissions([Permission::CertifyElectionResults]);
        $financeStaff = $this->createUserWithPermissions([Permission::ViewFinancialReports]);
        $outsider = User::factory()->create(['member_id' => null]);

        $memberA = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SYN-4001',
        ]);
        $memberAUser = User::factory()->forMember($memberA)->create();

        $memberB = Member::factory()->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
            'pma_number' => 'PMA-SYN-4002',
        ]);

        $election = $this->createOpenSyntheticElection($setupOperator, ballotMinSelections: 1);
        $position = ElectionPosition::factory()->create([
            'election_id' => $election->id,
            'title' => 'President',
            'seat_count' => 1,
            'is_active' => true,
        ]);
        $candidate = ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'election_position_id' => $position->id,
            'display_name' => 'Dr. Secret Slate Nominee',
            'candidate_code' => 'SYN-SECRET-01',
            'status' => ElectionCandidateStatus::Active,
        ]);

        $this->createAndFreezeRollVersion(
            actor: $rollOfficer,
            election: $election,
            admittedMembers: [$memberA, $memberB],
            listSource: 'Synthetic COMELEC Roll v1',
            authorityReference: 'SYN-ROLL-V1-2027',
        );

        $confirmation = app(ConfirmPrivateBallot::class)->execute(
            actor: $memberAUser,
            election: $election,
            candidateIds: [$candidate->id],
            idempotencyKey: 'syn-e4-participation-1',
        );

        $url = route('staff.elections.participation.show', ['election' => $election->id]);

        foreach ([$setupOperator, $rollOfficer, $observer, $countsOfficer, $interimCountsOfficer, $certifier, $financeStaff, $memberAUser, $outsider] as $denied) {
            $this->actingAs($denied)->get($url)->assertForbidden();
        }

        $this->actingAs($participationOfficer)
            ->get(route('staff.elections.voter-roll.show', ['election' => $election->id]))
            ->assertForbidden();

        $response = $this->actingAs($participationOfficer)->get($url);

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/elections/participation')
                ->where('reportCode', 'EL-PART')
                ->where('election.id', (string) $election->id)
                ->where('denominator.hasAuthoritativeRoll', true)
                ->where('denominator.versionNumber', 1)
                ->where('denominator.listSource', 'Synthetic COMELEC Roll v1')
                ->where('denominator.authorityReference', 'SYN-ROLL-V1-2027')
                ->where('denominator.admittedCount', 2)
                ->where('denominator.isEmpty', false)
                ->where('summary.confirmedParticipationsCount', 1)
                ->where('summary.participationsOnCurrentRollCount', 1)
                ->where('summary.participationsPriorRollOnlyCount', 0)
                ->where('summary.admittedDenominatorCount', 2)
                ->where('summary.turnoutPercent', 50)
                ->where('summary.turnoutPercentDisplay', '50.00%')
                ->has('participants', 1)
                ->where('participants.0.memberId', (string) $memberA->id)
                ->where('participants.0.pmaNumber', 'PMA-SYN-4001')
                ->where('participants.0.recordedRollVersionNumber', 1)
                ->where('participants.0.isAdmittedOnCurrentRoll', true)
                ->where('governance.holdReference', 'GATE-01')
                ->where('governance.adrReference', 'ADR 0002')
            );

        $serializedPayload = json_encode($response->viewData('page'));
        $this->assertIsString($serializedPayload);
        $this->assertStringNotContainsString('Dr. Secret Slate Nominee', $serializedPayload);
        $this->assertStringNotContainsString('SYN-SECRET-01', $serializedPayload);
        $this->assertStringNotContainsString($confirmation->participation->receipt_reference, $serializedPayload);
        $this->assertStringNotContainsString('ballotUuid', $serializedPayload);
        $this->assertStringNotContainsString('voteCount', $serializedPayload);
        $this->assertStringNotContainsString('abstentionBallotsCount', $serializedPayload);
    }

    public function test_participation_report_counts_repeated_confirmation_once_updates_denominator_on_roster_correction_and_handles_empty_denominator(): void
    {
        $rollOfficer = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionVoterRoll]);
        $setupOperator = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionSetup]);
        $participationOfficer = $this->createUserWithPermissions([Permission::ViewElectionParticipation]);

        $memberA = Member::factory()->create(['first_name' => 'Elena', 'last_name' => 'Santos']);
        $memberAUser = User::factory()->forMember($memberA)->create();
        $memberB = Member::factory()->create(['first_name' => 'Marco', 'last_name' => 'Reyes']);
        $memberC = Member::factory()->create(['first_name' => 'Clara', 'last_name' => 'Mendoza']);

        $election = $this->createOpenSyntheticElection($setupOperator, ballotMinSelections: 1);
        $position = ElectionPosition::factory()->create([
            'election_id' => $election->id,
            'title' => 'President',
            'seat_count' => 1,
            'is_active' => true,
        ]);
        $candidate = ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'election_position_id' => $position->id,
            'display_name' => 'Dr. Nominee Alpha',
            'status' => ElectionCandidateStatus::Active,
        ]);

        $this->actingAs($participationOfficer)
            ->get(route('staff.elections.participation.show', ['election' => $election->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('denominator.hasAuthoritativeRoll', false)
                ->where('denominator.admittedCount', 0)
                ->where('denominator.isEmpty', true)
                ->where('summary.confirmedParticipationsCount', 0)
                ->where('summary.turnoutPercent', null)
                ->where('summary.turnoutPercentDisplay', 'N/A')
            );

        $this->createAndFreezeRollVersion(
            actor: $rollOfficer,
            election: $election,
            admittedMembers: [$memberA, $memberB],
            listSource: 'Synthetic Roll v1',
            authorityReference: 'SYN-ROLL-V1',
        );

        $first = app(ConfirmPrivateBallot::class)->execute(
            actor: $memberAUser,
            election: $election,
            candidateIds: [$candidate->id],
            idempotencyKey: 'syn-repeat-key-01',
        );
        $this->assertFalse($first->wasReplay);

        $replay = app(ConfirmPrivateBallot::class)->execute(
            actor: $memberAUser,
            election: $election,
            candidateIds: [$candidate->id],
            idempotencyKey: 'syn-repeat-key-01',
        );
        $this->assertTrue($replay->wasReplay);

        try {
            app(ConfirmPrivateBallot::class)->execute(
                actor: $memberAUser,
                election: $election,
                candidateIds: [$candidate->id],
                idempotencyKey: 'syn-repeat-key-02',
            );
            $this->fail('Expected ValidationException on second ballot confirmation attempt.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('ballot', $exception->errors());
        }

        $v2Draft = app(CreateElectionVoterRollVersion::class)->execute(
            actor: $rollOfficer,
            election: $election,
            listSource: 'Synthetic Corrected Roll v2',
            authorityReference: 'SYN-ROLL-V2-CORR',
            changeSummary: 'Admitted verified late member C on corrected roll v2.',
        );
        app(AddElectionVoterRollEntry::class)->execute(
            actor: $rollOfficer,
            election: $election,
            version: $v2Draft,
            entryStatus: ElectionVoterRollEntryStatus::Admitted,
            admissionBasis: ElectionVoterRollAdmissionBasis::NewlyAdmitted,
            memberId: $memberC->id,
            legacyIdentityCandidateId: null,
            sourceReference: 'SYN-CORR-ADD-C',
            authorityReference: 'SYN-ROLL-V2-CORR',
            contactChannelStatus: ElectionVoterContactChannelStatus::MemberVerified,
            changeReason: 'Approved roster addition',
        );
        app(FreezeElectionVoterRollVersion::class)->execute(
            actor: $rollOfficer,
            election: $election,
            version: $v2Draft,
        );

        $this->actingAs($participationOfficer)
            ->get(route('staff.elections.participation.show', ['election' => $election->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('denominator.versionNumber', 2)
                ->where('denominator.listSource', 'Synthetic Corrected Roll v2')
                ->where('denominator.authorityReference', 'SYN-ROLL-V2-CORR')
                ->where('denominator.admittedCount', 3)
                ->where('denominator.frozenVersionsCount', 2)
                ->where('summary.confirmedParticipationsCount', 1)
                ->where('summary.participationsOnCurrentRollCount', 1)
                ->where('summary.participationsPriorRollOnlyCount', 0)
                ->where('summary.turnoutPercent', 33.33)
                ->where('summary.turnoutPercentDisplay', '33.33%')
                ->has('participants', 1)
                ->where('participants.0.recordedRollVersionNumber', 1)
                ->where('participants.0.isAdmittedOnCurrentRoll', true)
            );

        $v3Draft = app(CreateElectionVoterRollVersion::class)->execute(
            actor: $rollOfficer,
            election: $election,
            listSource: 'Synthetic Corrected Roll v3',
            authorityReference: 'SYN-ROLL-V3-REM',
            changeSummary: 'Removed member A from v3 after prior vote.',
        );
        $entryAInV3 = $v3Draft->entries()->where('member_id', $memberA->id)->firstOrFail();
        app(RemoveElectionVoterRollEntry::class)->execute(
            actor: $rollOfficer,
            election: $election,
            version: $v3Draft,
            entry: $entryAInV3,
            authorityReference: 'SYN-ROLL-V3-REM',
            changeReason: 'Synthetic removal correction test.',
        );
        app(FreezeElectionVoterRollVersion::class)->execute(
            actor: $rollOfficer,
            election: $election,
            version: $v3Draft,
        );

        $this->actingAs($participationOfficer)
            ->get(route('staff.elections.participation.show', ['election' => $election->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('denominator.versionNumber', 3)
                ->where('denominator.admittedCount', 2)
                ->where('denominator.removedCount', 1)
                ->where('summary.confirmedParticipationsCount', 1)
                ->where('summary.participationsOnCurrentRollCount', 0)
                ->where('summary.participationsPriorRollOnlyCount', 1)
                ->where('summary.turnoutPercent', 50)
                ->where('participants.0.recordedRollVersionNumber', 1)
                ->where('participants.0.isAdmittedOnCurrentRoll', false)
            );

        $zeroAdmittedElection = $this->createOpenSyntheticElection($setupOperator, ballotMinSelections: 1);
        ElectionVoterRollVersion::query()->create([
            'election_id' => $zeroAdmittedElection->id,
            'version_number' => 1,
            'status' => ElectionVoterRollVersionStatus::Frozen,
            'is_current' => true,
            'list_source' => 'Empty Frozen Synthetic Roll',
            'authority_reference' => 'SYN-EMPTY-ROLL-1',
            'effective_changes_snapshot' => [
                'parent_version_number' => null,
                'admitted_count' => 0,
                'carried_forward_count' => 0,
                'newly_admitted_count' => 0,
                'exempt_count' => 0,
                'removed_count' => 0,
                'held_unresolved_count' => 0,
            ],
            'frozen_at' => CarbonImmutable::now('UTC'),
            'frozen_by_user_id' => $rollOfficer->id,
            'created_by_user_id' => $rollOfficer->id,
            'updated_by_user_id' => $rollOfficer->id,
        ]);

        $this->actingAs($participationOfficer)
            ->get(route('staff.elections.participation.show', ['election' => $zeroAdmittedElection->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('denominator.hasAuthoritativeRoll', true)
                ->where('denominator.versionNumber', 1)
                ->where('denominator.admittedCount', 0)
                ->where('denominator.isEmpty', true)
                ->where('summary.turnoutPercent', null)
                ->where('summary.turnoutPercentDisplay', 'N/A')
            );
    }

    public function test_aggregate_counts_enforces_privilege_boundaries_and_suppresses_interim_counts_without_explicit_authorization(): void
    {
        $rollOfficer = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionVoterRoll]);
        $setupOperator = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionSetup]);
        $observer = $this->createUserWithPermissions([Permission::ViewElections]);
        $participationOfficer = $this->createUserWithPermissions([Permission::ViewElectionParticipation]);
        $countsOfficer = $this->createUserWithPermissions([Permission::ViewElectionCounts]);
        $interimOnlyOfficer = $this->createUserWithPermissions([Permission::ViewElectionInterimCounts]);
        $interimCountsOfficer = $this->createUserWithPermissions([Permission::ViewElectionCounts, Permission::ViewElectionInterimCounts]);
        $certifier = $this->createUserWithPermissions([Permission::CertifyElectionResults]);
        $outsider = User::factory()->create(['member_id' => null]);

        $memberA = Member::factory()->create(['first_name' => 'Elena', 'last_name' => 'Santos']);
        $memberAUser = User::factory()->forMember($memberA)->create();
        $memberB = Member::factory()->create(['first_name' => 'Marco', 'last_name' => 'Reyes']);

        $defaultOpenElection = $this->createOpenSyntheticElection(
            creator: $setupOperator,
            ballotMinSelections: 1,
            interimCountsAuthorized: false,
            interimCountsAuthorityReference: null,
        );
        $position = ElectionPosition::factory()->create([
            'election_id' => $defaultOpenElection->id,
            'title' => 'President',
            'seat_count' => 1,
            'is_active' => true,
        ]);
        $candidate = ElectionCandidate::factory()->create([
            'election_id' => $defaultOpenElection->id,
            'election_position_id' => $position->id,
            'display_name' => 'Dr. Candidate One',
            'status' => ElectionCandidateStatus::Active,
        ]);

        $this->createAndFreezeRollVersion(
            actor: $rollOfficer,
            election: $defaultOpenElection,
            admittedMembers: [$memberA, $memberB],
            listSource: 'Synthetic Open Roll v1',
            authorityReference: 'SYN-OPEN-V1',
        );

        app(ConfirmPrivateBallot::class)->execute(
            actor: $memberAUser,
            election: $defaultOpenElection,
            candidateIds: [$candidate->id],
            idempotencyKey: 'syn-open-ballot-1',
        );

        $countsUrl = route('staff.elections.counts.show', ['election' => $defaultOpenElection->id]);
        $filingUrl = route('staff.elections.counts.filing', ['election' => $defaultOpenElection->id]);

        foreach ([$setupOperator, $rollOfficer, $observer, $participationOfficer, $interimOnlyOfficer, $certifier, $memberAUser, $outsider] as $denied) {
            $this->actingAs($denied)->get($countsUrl)->assertForbidden();
            $this->actingAs($denied)->get($filingUrl)->assertForbidden();
        }

        $this->actingAs($countsOfficer)
            ->get(route('staff.elections.voter-roll.show', ['election' => $defaultOpenElection->id]))
            ->assertForbidden();

        $executedSql = [];
        DB::listen(static function (QueryExecuted $query) use (&$executedSql): void {
            $executedSql[] = strtolower($query->sql);
        });

        $suppressedForCountsOfficer = $this->actingAs($countsOfficer)->get($countsUrl);
        $suppressedForCountsOfficer->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/elections/counts')
                ->where('disclosure.countsSuppressed', true)
                ->where('disclosure.isInterim', true)
                ->where('disclosure.status', 'interim_suppressed')
                ->where('disclosure.canOpenFilingView', false)
                ->where('tally', null)
                ->where('positions', [])
                ->where('denominator.versionNumber', 1)
                ->where('denominator.admittedCount', 2)
            );

        foreach ($executedSql as $sql) {
            $this->assertStringNotContainsString('election_ballots', $sql);
            $this->assertStringNotContainsString('election_ballot_selections', $sql);
        }

        $this->actingAs($countsOfficer)->get($filingUrl)->assertForbidden();

        $this->actingAs($interimCountsOfficer)
            ->get($countsUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('disclosure.countsSuppressed', true)
                ->where('disclosure.status', 'interim_suppressed')
                ->where('tally', null)
                ->where('positions', [])
            );

        $this->actingAs($interimCountsOfficer)->get($filingUrl)->assertForbidden();

        $authorizedInterimElection = $this->createOpenSyntheticElection(
            creator: $setupOperator,
            ballotMinSelections: 1,
            interimCountsAuthorized: true,
            interimCountsAuthorityReference: 'SYN-COMELEC-INTERIM-2027-09',
        );
        $pos2 = ElectionPosition::factory()->create([
            'election_id' => $authorizedInterimElection->id,
            'title' => 'Secretary',
            'seat_count' => 1,
            'is_active' => true,
        ]);
        $cand2 = ElectionCandidate::factory()->create([
            'election_id' => $authorizedInterimElection->id,
            'election_position_id' => $pos2->id,
            'display_name' => 'Dr. Interim Candidate',
            'status' => ElectionCandidateStatus::Active,
        ]);

        $this->createAndFreezeRollVersion(
            actor: $rollOfficer,
            election: $authorizedInterimElection,
            admittedMembers: [$memberA, $memberB],
            listSource: 'Synthetic Interim Roll v1',
            authorityReference: 'SYN-INTERIM-V1',
        );

        app(ConfirmPrivateBallot::class)->execute(
            actor: $memberAUser,
            election: $authorizedInterimElection,
            candidateIds: [$cand2->id],
            idempotencyKey: 'syn-interim-ballot-1',
        );

        $authorizedCountsUrl = route('staff.elections.counts.show', ['election' => $authorizedInterimElection->id]);
        $authorizedFilingUrl = route('staff.elections.counts.filing', ['election' => $authorizedInterimElection->id]);

        $this->actingAs($countsOfficer)
            ->get($authorizedCountsUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('disclosure.countsSuppressed', true)
                ->where('disclosure.status', 'interim_suppressed')
                ->where('tally', null)
            );
        $this->actingAs($countsOfficer)->get($authorizedFilingUrl)->assertForbidden();

        $this->actingAs($interimCountsOfficer)
            ->get($authorizedCountsUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/elections/counts')
                ->where('disclosure.countsSuppressed', false)
                ->where('disclosure.isInterim', true)
                ->where('disclosure.status', 'interim_authorized')
                ->where('disclosure.interimAuthorityReference', 'SYN-COMELEC-INTERIM-2027-09')
                ->where('disclosure.canOpenFilingView', true)
                ->where('tally.acceptedBallotsCount', 1)
                ->where('tally.admittedDenominatorCount', 2)
                ->where('tally.turnoutPercent', 50)
                ->where('tally.abstentionAllowed', false)
                ->where('tally.abstentionBallotsCount', null)
                ->where('positions.0.candidates.0.voteCount', 1)
            );

        $this->actingAs($interimCountsOfficer)
            ->get($authorizedFilingUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/elections/counts-filing')
                ->where('reportCode', 'EL-CNT-FILE')
                ->where('disclosure.isInterim', true)
                ->where('disclosure.interimAuthorityReference', 'SYN-COMELEC-INTERIM-2027-09')
                ->where('tally.acceptedBallotsCount', 1)
                ->where('positions.0.candidates.0.voteCount', 1)
            );
    }

    public function test_post_close_aggregate_counts_and_filing_handle_abstention_only_when_allowed_repeated_confirmation_roster_correction_empty_denominator_and_zero_voter_choice_links(): void
    {
        $rollOfficer = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionVoterRoll]);
        $setupOperator = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionSetup]);
        $countsOfficer = $this->createUserWithPermissions([Permission::ViewElectionCounts]);

        $memberA = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'VoterAlphaSecret',
            'pma_number' => 'PMA-VOTER-9001',
        ]);
        $memberAUser = User::factory()->forMember($memberA)->create([
            'email' => 'elena.voteralpha@synthetic.acms.test',
        ]);

        $memberB = Member::factory()->create([
            'first_name' => 'Marco',
            'last_name' => 'VoterBetaSecret',
            'pma_number' => 'PMA-VOTER-9002',
        ]);
        $memberBUser = User::factory()->forMember($memberB)->create([
            'email' => 'marco.voterbeta@synthetic.acms.test',
        ]);

        $memberC = Member::factory()->create([
            'first_name' => 'Clara',
            'last_name' => 'VoterGammaSecret',
            'pma_number' => 'PMA-VOTER-9003',
        ]);

        $election = $this->createOpenSyntheticElection(
            creator: $setupOperator,
            ballotMinSelections: 0,
            interimCountsAuthorized: false,
            interimCountsAuthorityReference: null,
        );

        $position = ElectionPosition::factory()->create([
            'election_id' => $election->id,
            'title' => 'President',
            'seat_count' => 1,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $candidateOne = ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'election_position_id' => $position->id,
            'display_name' => 'Dr. Nominee One',
            'candidate_code' => 'SYN-NOM-01',
            'sort_order' => 1,
            'status' => ElectionCandidateStatus::Active,
        ]);

        $candidateTwo = ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'election_position_id' => $position->id,
            'display_name' => 'Dr. Nominee Two',
            'candidate_code' => 'SYN-NOM-02',
            'sort_order' => 2,
            'status' => ElectionCandidateStatus::Active,
        ]);

        $this->createAndFreezeRollVersion(
            actor: $rollOfficer,
            election: $election,
            admittedMembers: [$memberA, $memberB],
            listSource: 'Synthetic COMELEC Roll v1',
            authorityReference: 'SYN-ROLL-V1-2027',
        );

        $confirmA = app(ConfirmPrivateBallot::class)->execute(
            actor: $memberAUser,
            election: $election,
            candidateIds: [$candidateOne->id],
            idempotencyKey: 'syn-postclose-a',
        );

        $replayA = app(ConfirmPrivateBallot::class)->execute(
            actor: $memberAUser,
            election: $election,
            candidateIds: [$candidateOne->id],
            idempotencyKey: 'syn-postclose-a',
        );
        $this->assertTrue($replayA->wasReplay);

        $confirmBAbstention = app(ConfirmPrivateBallot::class)->execute(
            actor: $memberBUser,
            election: $election,
            candidateIds: [],
            idempotencyKey: 'syn-postclose-b-abstain',
        );
        $this->assertFalse($confirmBAbstention->wasReplay);

        $v2Draft = app(CreateElectionVoterRollVersion::class)->execute(
            actor: $rollOfficer,
            election: $election,
            listSource: 'Synthetic COMELEC Corrected Roll v2',
            authorityReference: 'SYN-ROLL-V2-2027',
            changeSummary: 'Admitted third voter in corrected v2 roll.',
        );
        app(AddElectionVoterRollEntry::class)->execute(
            actor: $rollOfficer,
            election: $election,
            version: $v2Draft,
            entryStatus: ElectionVoterRollEntryStatus::Admitted,
            admissionBasis: ElectionVoterRollAdmissionBasis::NewlyAdmitted,
            memberId: $memberC->id,
            legacyIdentityCandidateId: null,
            sourceReference: 'SYN-V2-ADD-C',
            authorityReference: 'SYN-ROLL-V2-2027',
            contactChannelStatus: ElectionVoterContactChannelStatus::MemberVerified,
            changeReason: 'Approved late admission',
        );
        app(FreezeElectionVoterRollVersion::class)->execute(
            actor: $rollOfficer,
            election: $election,
            version: $v2Draft,
        );

        $election->update([
            'voting_opens_at' => CarbonImmutable::now('UTC')->subHours(4),
            'voting_closes_at' => CarbonImmutable::now('UTC')->subMinute(),
        ]);

        $countsResponse = $this->actingAs($countsOfficer)
            ->get(route('staff.elections.counts.show', ['election' => $election->id]));

        $countsResponse->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/elections/counts')
                ->where('reportCode', 'EL-CNT')
                ->where('window.isClosed', true)
                ->where('disclosure.countsSuppressed', false)
                ->where('disclosure.isInterim', false)
                ->where('disclosure.status', 'post_close_authorized')
                ->where('disclosure.canOpenFilingView', true)
                ->where('denominator.versionNumber', 2)
                ->where('denominator.listSource', 'Synthetic COMELEC Corrected Roll v2')
                ->where('denominator.authorityReference', 'SYN-ROLL-V2-2027')
                ->where('denominator.admittedCount', 3)
                ->where('denominator.frozenVersionsCount', 2)
                ->where('tally.acceptedBallotsCount', 2)
                ->where('tally.admittedDenominatorCount', 3)
                ->where('tally.turnoutPercent', 66.67)
                ->where('tally.turnoutPercentDisplay', '66.67%')
                ->where('tally.abstentionAllowed', true)
                ->where('tally.abstentionBallotsCount', 1)
                ->where('tally.ballotsWithSelectionsCount', 1)
                ->where('tally.totalSelectionsCastCount', 1)
                ->has('positions', 1)
                ->where('positions.0.totalSelectionsCount', 1)
                ->where('positions.0.ballotsMarkingPositionCount', 1)
                ->where('positions.0.positionAbstentionsCount', 1)
                ->where('positions.0.candidates.0.displayName', 'Dr. Nominee One')
                ->where('positions.0.candidates.0.voteCount', 1)
                ->where('positions.0.candidates.0.shareOfAcceptedBallotsDisplay', '50.00%')
                ->where('positions.0.candidates.1.displayName', 'Dr. Nominee Two')
                ->where('positions.0.candidates.1.voteCount', 0)
                ->where('positions.0.candidates.1.shareOfAcceptedBallotsDisplay', '0.00%')
            );

        $filingResponse = $this->actingAs($countsOfficer)
            ->get(route('staff.elections.counts.filing', ['election' => $election->id]));

        $filingResponse->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/elections/counts-filing')
                ->where('reportCode', 'EL-CNT-FILE')
                ->where('denominator.versionNumber', 2)
                ->where('tally.acceptedBallotsCount', 2)
                ->where('tally.abstentionBallotsCount', 1)
                ->where('positions.0.candidates.0.voteCount', 1)
                ->where('governance.holdReference', 'GATE-01')
                ->where('governance.adrReference', 'ADR 0002')
            );

        foreach ([$countsResponse, $filingResponse] as $response) {
            $payload = json_encode($response->viewData('page'));
            $this->assertIsString($payload);
            $this->assertStringNotContainsString('VoterAlphaSecret', $payload);
            $this->assertStringNotContainsString('VoterBetaSecret', $payload);
            $this->assertStringNotContainsString('VoterGammaSecret', $payload);
            $this->assertStringNotContainsString('PMA-VOTER-9001', $payload);
            $this->assertStringNotContainsString('PMA-VOTER-9002', $payload);
            $this->assertStringNotContainsString('elena.voteralpha@synthetic.acms.test', $payload);
            $this->assertStringNotContainsString('marco.voterbeta@synthetic.acms.test', $payload);
            $this->assertStringNotContainsString($confirmA->participation->receipt_reference, $payload);
            $this->assertStringNotContainsString($confirmBAbstention->participation->receipt_reference, $payload);
            $this->assertStringNotContainsString('memberId', $payload);
            $this->assertStringNotContainsString('member_id', $payload);
            $this->assertStringNotContainsString('ballotUuid', $payload);
            $this->assertStringNotContainsString('ballot_uuid', $payload);
            $this->assertStringNotContainsString('receiptReference', $payload);
        }

        $closedEmptyDenominatorElection = Election::factory()->create([
            'preparation_status' => ElectionPreparationStatus::Prepared,
            'voting_status' => ElectionVotingStatus::Disabled,
            'is_synthetic_rehearsal' => true,
            'ballot_min_selections' => 1,
            'ballot_max_selections' => 5,
            'voting_opens_at' => CarbonImmutable::now('UTC')->subHours(3),
            'voting_closes_at' => CarbonImmutable::now('UTC')->subMinute(),
            'prepared_at' => CarbonImmutable::now('UTC')->subHours(4),
            'prepared_by_user_id' => $setupOperator->id,
            'created_by_user_id' => $setupOperator->id,
            'updated_by_user_id' => $setupOperator->id,
        ]);

        $this->actingAs($countsOfficer)
            ->get(route('staff.elections.counts.show', ['election' => $closedEmptyDenominatorElection->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('denominator.hasAuthoritativeRoll', false)
                ->where('denominator.admittedCount', 0)
                ->where('denominator.isEmpty', true)
                ->where('tally.acceptedBallotsCount', 0)
                ->where('tally.turnoutPercent', null)
                ->where('tally.turnoutPercentDisplay', 'N/A')
                ->where('tally.abstentionAllowed', false)
                ->where('tally.abstentionBallotsCount', null)
            );
    }

    public function test_election_overview_exposes_only_scoped_capabilities_and_keeps_certification_unavailable(): void
    {
        $setupOperator = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionSetup]);
        $participationOfficer = $this->createUserWithPermissions([Permission::ViewElectionParticipation]);
        $countsOfficer = $this->createUserWithPermissions([Permission::ViewElectionCounts]);
        $certifier = $this->createUserWithPermissions([Permission::CertifyElectionResults]);

        $closedElection = Election::factory()->create([
            'preparation_status' => ElectionPreparationStatus::Prepared,
            'voting_status' => ElectionVotingStatus::Disabled,
            'is_synthetic_rehearsal' => true,
            'voting_opens_at' => CarbonImmutable::now('UTC')->subHours(3),
            'voting_closes_at' => CarbonImmutable::now('UTC')->subMinute(),
            'prepared_at' => CarbonImmutable::now('UTC')->subHours(4),
            'prepared_by_user_id' => $setupOperator->id,
            'created_by_user_id' => $setupOperator->id,
            'updated_by_user_id' => $setupOperator->id,
        ]);

        foreach ([$participationOfficer, $countsOfficer, $certifier] as $scopedUser) {
            $this->assertSame('staff.elections.index', $scopedUser->defaultHomeRouteName());
            $this->actingAs($scopedUser)
                ->get(route('staff.elections.index'))
                ->assertOk();
        }

        $this->actingAs($participationOfficer)
            ->get(route('staff.elections.show', ['election' => $closedElection->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewVoterRoll', false)
                ->where('canViewParticipation', true)
                ->where('canViewCounts', false)
                ->where('canOpenCountsFiling', false)
                ->where('canCertifyResults', false)
                ->where('hasCertificationPermission', false)
            );

        $this->actingAs($countsOfficer)
            ->get(route('staff.elections.show', ['election' => $closedElection->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewVoterRoll', false)
                ->where('canViewParticipation', false)
                ->where('canViewCounts', true)
                ->where('canOpenCountsFiling', true)
                ->where('canCertifyResults', false)
                ->where('hasCertificationPermission', false)
            );

        $this->actingAs($certifier)
            ->get(route('staff.elections.show', ['election' => $closedElection->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewVoterRoll', false)
                ->where('canViewParticipation', false)
                ->where('canViewCounts', false)
                ->where('canOpenCountsFiling', false)
                ->where('canCertifyResults', true)
                ->where('hasCertificationPermission', true)
            );
    }

    public function test_report_endpoints_return_403_for_unauthorized_actors_on_nonexistent_election_ids_while_authorized_actors_receive_404(): void
    {
        $setupOperator = $this->createUserWithPermissions([Permission::ViewElections, Permission::ManageElectionSetup]);
        $participationOfficer = $this->createUserWithPermissions([Permission::ViewElectionParticipation]);
        $countsOfficer = $this->createUserWithPermissions([Permission::ViewElectionCounts]);
        $certifier = $this->createUserWithPermissions([Permission::CertifyElectionResults]);
        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $participationUrl = route('staff.elections.participation.show', ['election' => 999999]);
        $countsUrl = route('staff.elections.counts.show', ['election' => 999999]);
        $filingUrl = route('staff.elections.counts.filing', ['election' => 999999]);

        foreach ([$setupOperator, $countsOfficer, $certifier, $memberUser, $outsider] as $deniedParticipation) {
            $this->actingAs($deniedParticipation)->get($participationUrl)->assertForbidden();
        }

        foreach ([$setupOperator, $participationOfficer, $certifier, $memberUser, $outsider] as $deniedCounts) {
            $this->actingAs($deniedCounts)->get($countsUrl)->assertForbidden();
            $this->actingAs($deniedCounts)->get($filingUrl)->assertForbidden();
        }

        $this->actingAs($participationOfficer)->get($participationUrl)->assertNotFound();
        $this->actingAs($countsOfficer)->get($countsUrl)->assertNotFound();
        $this->actingAs($countsOfficer)->get($filingUrl)->assertNotFound();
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

    private function createOpenSyntheticElection(
        User $creator,
        int $ballotMinSelections = 1,
        bool $interimCountsAuthorized = false,
        ?string $interimCountsAuthorityReference = null,
    ): Election {
        $now = CarbonImmutable::now('UTC');

        return Election::factory()->create([
            'preparation_status' => ElectionPreparationStatus::Prepared,
            'voting_status' => ElectionVotingStatus::Disabled,
            'is_synthetic_rehearsal' => true,
            'ballot_min_selections' => $ballotMinSelections,
            'ballot_max_selections' => 10,
            'interim_counts_authorized' => $interimCountsAuthorized,
            'interim_counts_authority_reference' => $interimCountsAuthorityReference,
            'voting_opens_at' => $now->subHour(),
            'voting_closes_at' => $now->addHours(2),
            'prepared_at' => $now->subHours(2),
            'prepared_by_user_id' => $creator->id,
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $creator->id,
        ]);
    }

    /**
     * @param  list<Member>  $admittedMembers
     */
    private function createAndFreezeRollVersion(
        User $actor,
        Election $election,
        array $admittedMembers,
        string $listSource,
        string $authorityReference,
    ): ElectionVoterRollVersion {
        $draft = app(CreateElectionVoterRollVersion::class)->execute(
            actor: $actor,
            election: $election,
            listSource: $listSource,
            authorityReference: $authorityReference,
            changeSummary: 'Synthetic roll fixture creation.',
        );

        foreach ($admittedMembers as $member) {
            app(AddElectionVoterRollEntry::class)->execute(
                actor: $actor,
                election: $election,
                version: $draft,
                entryStatus: ElectionVoterRollEntryStatus::Admitted,
                admissionBasis: ElectionVoterRollAdmissionBasis::ApprovedRollList,
                memberId: $member->id,
                legacyIdentityCandidateId: null,
                sourceReference: sprintf('SYN-SRC-%d', $member->id),
                authorityReference: $authorityReference,
                contactChannelStatus: ElectionVoterContactChannelStatus::MemberVerified,
            );
        }

        return app(FreezeElectionVoterRollVersion::class)->execute(
            actor: $actor,
            election: $election,
            version: $draft,
        );
    }
}
