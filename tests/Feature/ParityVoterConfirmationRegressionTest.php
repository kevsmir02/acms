<?php

namespace Tests\Feature;

use App\Contracts\Elections\ElectionBallotStore;
use App\Enums\ElectionCandidateStatus;
use App\Enums\ElectionPreparationStatus;
use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\ElectionVoterRollVersionStatus;
use App\Enums\ElectionVotingStatus;
use App\Enums\MemberStanding;
use App\Enums\Permission;
use App\Models\Election;
use App\Models\ElectionBallot;
use App\Models\ElectionBallotSelection;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\ElectionVoterParticipation;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollVersion;
use App\Models\Member;
use App\Models\User;
use App\Support\Elections\DatabaseElectionBallotStore;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class ParityVoterConfirmationRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_matrix_57_authenticated_voter_sees_accepted_selections_in_confirming_session_without_persistent_ballot_linkage(): void
    {
        [$actor, $election, $positions, $candidates] = $this->seedPreparedRehearsalElection();
        [$voterUser, $voterMember] = $this->createLinkedActiveMemberUser();
        [$otherVoterUser, $otherVoterMember] = $this->createLinkedActiveMemberUser();

        $this->freezeRollWithEntries($election, $actor, [
            ['member' => $voterMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
            ['member' => $otherVoterMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
        ]);

        $chosenPresident = $candidates->firstWhere('election_position_id', $positions[0]->id);
        $chosenVp = $candidates->firstWhere('election_position_id', $positions[1]->id);

        $this->actingAs($voterUser)
            ->post(route('member.elections.ballot.confirm', ['election' => $election->id]), [
                'candidate_ids' => [$chosenPresident->id, $chosenVp->id],
                'idempotency_key' => 'idem-matrix-57-e6-confirm',
                'expected_window_opens_at' => $election->voting_opens_at->utc()->toIso8601String(),
                'expected_window_closes_at' => $election->voting_closes_at->utc()->toIso8601String(),
            ])
            ->assertRedirect(route('member.elections.ballot.show', ['election' => $election->id]))
            ->assertSessionHas('status');

        $participation = ElectionVoterParticipation::query()->where('member_id', $voterMember->id)->sole();
        $ballot = ElectionBallot::query()->where('election_id', $election->id)->sole();

        $confirmingSessionPage = $this->actingAs($voterUser)
            ->get(route('member.elections.ballot.show', ['election' => $election->id]))
            ->assertOk();

        $props = $confirmingSessionPage->viewData('page')['props'];

        $this->assertSame($participation->receipt_reference, $props['participation']['receiptReference']);
        $this->assertIsArray($props['acceptedSelectionSummary'] ?? null);
        $this->assertSame('confirming_session_only', $props['acceptedSelectionSummary']['scope']);
        $this->assertSame(2, $props['acceptedSelectionSummary']['totalSelections']);
        $this->assertCount(2, $props['acceptedSelectionSummary']['positions']);
        $this->assertSame($positions[0]->title, $props['acceptedSelectionSummary']['positions'][0]['positionTitle']);
        $this->assertSame([$chosenPresident->display_name], array_column($props['acceptedSelectionSummary']['positions'][0]['candidates'], 'displayName'));
        $this->assertSame($positions[1]->title, $props['acceptedSelectionSummary']['positions'][1]['positionTitle']);
        $this->assertSame([$chosenVp->display_name], array_column($props['acceptedSelectionSummary']['positions'][1]['candidates'], 'displayName'));

        $encodedProps = json_encode($props, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($ballot->ballot_uuid, $encodedProps);

        $this->assertFalse(Schema::hasColumn('election_voter_participations', 'election_ballot_id'));
        $this->assertFalse(Schema::hasColumn('election_voter_participations', 'ballot_uuid'));
        $this->assertFalse(Schema::hasColumn('election_ballots', 'member_id'));
        $this->assertFalse(Schema::hasColumn('election_ballots', 'user_id'));

        $rawSessionPayloads = DB::table('sessions')->pluck('payload')->implode("\n");
        $this->assertStringNotContainsString($chosenPresident->display_name, $rawSessionPayloads);
        $this->assertStringNotContainsString($chosenVp->display_name, $rawSessionPayloads);

        $this->actingAs($voterUser)
            ->post(route('member.elections.ballot.confirm', ['election' => $election->id]), [
                'candidate_ids' => [$chosenPresident->id, $chosenVp->id],
                'idempotency_key' => 'idem-matrix-57-e6-confirm',
            ])
            ->assertRedirect(route('member.elections.ballot.show', ['election' => $election->id]))
            ->assertSessionHasNoErrors();

        $retryPageProps = $this->actingAs($voterUser)
            ->get(route('member.elections.ballot.show', ['election' => $election->id]))
            ->assertOk()
            ->viewData('page')['props'];

        $this->assertSame(1, ElectionVoterParticipation::query()->where('election_id', $election->id)->count());
        $this->assertSame(1, ElectionBallot::query()->where('election_id', $election->id)->count());
        $this->assertIsArray($retryPageProps['acceptedSelectionSummary'] ?? null);
        $this->assertSame(2, $retryPageProps['acceptedSelectionSummary']['totalSelections']);

        $this->flushSession();

        $freshSessionProps = $this->actingAs($voterUser)
            ->get(route('member.elections.ballot.show', ['election' => $election->id]))
            ->assertOk()
            ->viewData('page')['props'];

        $this->assertSame($participation->receipt_reference, $freshSessionProps['participation']['receiptReference']);
        $this->assertArrayHasKey('acceptedSelectionSummary', $freshSessionProps);
        $this->assertNull($freshSessionProps['acceptedSelectionSummary']);

        $otherVoterProps = $this->actingAs($otherVoterUser)
            ->get(route('member.elections.ballot.show', ['election' => $election->id]))
            ->assertOk()
            ->viewData('page')['props'];
        $this->assertNull($otherVoterProps['acceptedSelectionSummary'] ?? null);

        $staffUser = User::factory()->create(['member_id' => null]);
        $staffUser->grantPermission(Permission::ViewElections);
        $staffUser->grantPermission(Permission::ViewElectionParticipation);
        $staffUser->grantPermission(Permission::ViewElectionCounts);

        $participationProps = $this->actingAs($staffUser)
            ->get(route('staff.elections.participation.show', ['election' => $election->id]))
            ->assertOk()
            ->viewData('page')['props'];

        $encodedStaffParticipation = json_encode($participationProps, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($chosenPresident->display_name, $encodedStaffParticipation);
        $this->assertStringNotContainsString($chosenVp->display_name, $encodedStaffParticipation);
        $this->assertStringNotContainsString($participation->receipt_reference, $encodedStaffParticipation);
    }

    public function test_matrix_57_failed_or_interrupted_ballot_confirmation_never_stores_session_selection_summary(): void
    {
        [$actor, $election, , $candidates] = $this->seedPreparedRehearsalElection();
        [$voterUser, $voterMember] = $this->createLinkedActiveMemberUser();

        $this->freezeRollWithEntries($election, $actor, [
            ['member' => $voterMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
        ]);

        $this->app->bind(ElectionBallotStore::class, static fn (): ElectionBallotStore => new class implements ElectionBallotStore
        {
            public function persistAnonymousBallot(
                Election $election,
                Collection $candidates,
                CarbonImmutable $submittedAt,
            ): ElectionBallot {
                throw new RuntimeException('Simulated commit interruption for Matrix 57 regression.');
            }
        });

        try {
            $this->withoutExceptionHandling();

            try {
                $this->actingAs($voterUser)
                    ->post(route('member.elections.ballot.confirm', ['election' => $election->id]), [
                        'candidate_ids' => [$candidates->first()->id],
                        'idempotency_key' => 'idem-matrix-57-interrupted',
                    ]);
                $this->fail('Expected simulated commit interruption.');
            } catch (RuntimeException) {
                $this->assertTrue(true);
            }
        } finally {
            $this->withExceptionHandling();
            $this->app->bind(ElectionBallotStore::class, DatabaseElectionBallotStore::class);
        }

        $afterFailureProps = $this->actingAs($voterUser)
            ->get(route('member.elections.ballot.show', ['election' => $election->id]))
            ->assertOk()
            ->viewData('page')['props'];

        $this->assertNull($afterFailureProps['participation']);
        $this->assertNull($afterFailureProps['acceptedSelectionSummary'] ?? null);
        $this->assertSame(0, ElectionVoterParticipation::query()->count());
        $this->assertSame(0, ElectionBallot::query()->count());
        $this->assertSame(0, ElectionBallotSelection::query()->count());
    }

    /**
     * @return array{0: User, 1: Election, 2: Collection<int, ElectionPosition>, 3: Collection<int, ElectionCandidate>}
     */
    private function seedPreparedRehearsalElection(): array
    {
        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::ViewElections);
        $actor->grantPermission(Permission::ManageElectionSetup);
        $actor->grantPermission(Permission::ManageElectionVoterRoll);

        $now = CarbonImmutable::now('UTC');
        $election = Election::factory()->create([
            'is_synthetic_rehearsal' => true,
            'preparation_status' => ElectionPreparationStatus::Prepared,
            'voting_status' => ElectionVotingStatus::Disabled,
            'prepared_at' => $now,
            'prepared_by_user_id' => $actor->id,
            'voting_opens_at' => $now->subHour(),
            'voting_closes_at' => $now->addHour(),
            'ballot_max_selections' => 15,
            'ballot_min_selections' => 1,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        $positions = collect();
        $candidates = collect();

        foreach ([
            ['title' => 'Synthetic President', 'seat_count' => 1],
            ['title' => 'Synthetic Vice President', 'seat_count' => 1],
        ] as $positionIndex => $spec) {
            $position = ElectionPosition::factory()->create([
                'election_id' => $election->id,
                'title' => $spec['title'],
                'seat_count' => $spec['seat_count'],
                'sort_order' => $positionIndex,
                'is_active' => true,
                'created_by_user_id' => $actor->id,
                'updated_by_user_id' => $actor->id,
            ]);
            $positions->push($position);

            for ($i = 1; $i <= 2; $i++) {
                $candidates->push(ElectionCandidate::factory()->create([
                    'election_id' => $election->id,
                    'election_position_id' => $position->id,
                    'display_name' => sprintf('Dr. %s Nominee %02d', $spec['title'], $i),
                    'candidate_code' => sprintf('P%d-C%d', $positionIndex + 1, $i),
                    'sort_order' => $i,
                    'status' => ElectionCandidateStatus::Active,
                    'created_by_user_id' => $actor->id,
                    'updated_by_user_id' => $actor->id,
                ]));
            }
        }

        return [$actor, $election, $positions, $candidates];
    }

    /**
     * @return array{0: User, 1: Member}
     */
    private function createLinkedActiveMemberUser(): array
    {
        $member = Member::factory()->create([
            'standing' => MemberStanding::Active,
        ]);

        $user = User::factory()->create([
            'member_id' => $member->id,
            'activated_at' => CarbonImmutable::now('UTC'),
        ]);

        return [$user, $member];
    }

    /**
     * @param  list<array{member: Member, status: ElectionVoterRollEntryStatus}>  $entries
     */
    private function freezeRollWithEntries(Election $election, User $actor, array $entries): ElectionVoterRollVersion
    {
        $version = ElectionVoterRollVersion::factory()->create([
            'election_id' => $election->id,
            'version_number' => 1,
            'status' => ElectionVoterRollVersionStatus::Draft,
            'is_current' => false,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        foreach ($entries as $item) {
            ElectionVoterRollEntry::factory()->create([
                'election_id' => $election->id,
                'election_voter_roll_version_id' => $version->id,
                'member_id' => $item['member']->id,
                'entry_status' => $item['status'],
                'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList,
                'grants_roll_eligibility' => true,
                'recorded_by_user_id' => $actor->id,
                'updated_by_user_id' => $actor->id,
            ]);
        }

        $version->forceFill([
            'status' => ElectionVoterRollVersionStatus::Frozen,
            'is_current' => true,
            'frozen_at' => CarbonImmutable::now('UTC'),
            'frozen_by_user_id' => $actor->id,
            'effective_changes_snapshot' => [
                'parent_version_number' => null,
                'admitted_count' => count($entries),
                'carried_forward_count' => 0,
                'newly_admitted_count' => count($entries),
                'exempt_count' => 0,
                'removed_count' => 0,
                'held_unresolved_count' => 0,
            ],
        ])->save();

        return $version;
    }
}
