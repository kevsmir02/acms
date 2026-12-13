<?php

namespace Tests\Feature;

use App\Actions\Elections\ConfirmPrivateBallot;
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
use App\Policies\ElectionPolicy;
use App\Support\Elections\DatabaseElectionBallotStore;
use App\Support\Elections\ElectionLiveVotingGuard;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use RuntimeException;
use Tests\TestCase;

class MemberPrivateBallotConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_voting_remains_disabled_and_non_synthetic_or_production_rehearsal_is_denied(): void
    {
        [$actor, $election, $positions, $candidates] = $this->seedPreparedRehearsalElection(
            isSyntheticRehearsal: false,
        );
        [$voterUser, $voterMember] = $this->createLinkedActiveMemberUser();
        $this->freezeRollWithEntries($election, $actor, [
            ['member' => $voterMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
        ]);

        $this->assertFalse(app(ElectionLiveVotingGuard::class)->isLiveVotingEnabled());
        $this->assertFalse(app(ElectionPolicy::class)->openVoting($actor, $election));
        $this->assertFalse(app(ElectionPolicy::class)->openVoting($voterUser, $election));

        $this->actingAs($voterUser)
            ->post(route('member.elections.ballot.confirm', ['election' => $election->id]), [
                'candidate_ids' => [$candidates->first()->id],
                'idempotency_key' => 'idem-live-blocked-1',
            ])
            ->assertForbidden();

        $this->assertSame(0, ElectionVoterParticipation::query()->count());
        $this->assertSame(0, ElectionBallot::query()->count());

        [$actor2, $syntheticElection, , $syntheticCandidates] = $this->seedPreparedRehearsalElection(
            isSyntheticRehearsal: true,
        );
        $this->freezeRollWithEntries($syntheticElection, $actor2, [
            ['member' => $voterMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
        ]);

        config()->set('acms.elections.synthetic_ballot_rehearsal_enabled', false);

        $this->actingAs($voterUser)
            ->post(route('member.elections.ballot.confirm', ['election' => $syntheticElection->id]), [
                'candidate_ids' => [$syntheticCandidates->first()->id],
                'idempotency_key' => 'idem-flag-disabled-1',
            ])
            ->assertForbidden();

        config()->set('acms.elections.synthetic_ballot_rehearsal_enabled', true);
        $this->app->detectEnvironment(static fn (): string => 'production');

        try {
            $this->actingAs($voterUser)
                ->withSession(['_token' => 'production-csrf-token'])
                ->post(route('member.elections.ballot.confirm', ['election' => $syntheticElection->id]), [
                    '_token' => 'production-csrf-token',
                    'candidate_ids' => [$syntheticCandidates->first()->id],
                    'idempotency_key' => 'idem-production-blocked-1',
                ])
                ->assertForbidden();

            try {
                app(ConfirmPrivateBallot::class)->execute(
                    actor: $voterUser,
                    election: $syntheticElection,
                    candidateIds: [$syntheticCandidates->first()->id],
                    idempotencyKey: 'idem-production-direct-1',
                );
                $this->fail('Expected AuthorizationException in production environment.');
            } catch (AuthorizationException) {
                $this->assertTrue(true);
            }
        } finally {
            $this->app->detectEnvironment(static fn (): string => 'testing');
        }

        $this->assertSame(0, ElectionVoterParticipation::query()->count());
        $this->assertSame(0, ElectionBallot::query()->count());
    }

    public function test_eligible_voter_confirms_15_selections_atomically_and_16_selections_is_rejected(): void
    {
        [$actor, $election, $positions, $candidates] = $this->seedPreparedRehearsalElection(
            isSyntheticRehearsal: true,
            positionSpecs: [
                ['title' => 'Synthetic Board Member', 'seat_count' => 16, 'candidate_count' => 17],
            ],
            maxSelections: 15,
            minSelections: 1,
        );
        [$voterUser, $voterMember] = $this->createLinkedActiveMemberUser();
        $this->freezeRollWithEntries($election, $actor, [
            ['member' => $voterMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
        ]);

        $sixteenCandidateIds = $candidates->take(16)->pluck('id')->all();

        $this->actingAs($voterUser)
            ->from(route('member.elections.ballot.show', ['election' => $election->id]))
            ->post(route('member.elections.ballot.confirm', ['election' => $election->id]), [
                'candidate_ids' => $sixteenCandidateIds,
                'idempotency_key' => 'idem-sixteen-rejected',
            ])
            ->assertRedirect(route('member.elections.ballot.show', ['election' => $election->id]))
            ->assertSessionHasErrors('candidate_ids');

        $this->assertSame(0, ElectionVoterParticipation::query()->count());
        $this->assertSame(0, ElectionBallot::query()->count());
        $this->assertSame(0, ElectionBallotSelection::query()->count());

        $fifteenCandidateIds = $candidates->take(15)->pluck('id')->all();

        $this->actingAs($voterUser)
            ->post(route('member.elections.ballot.confirm', ['election' => $election->id]), [
                'candidate_ids' => $fifteenCandidateIds,
                'idempotency_key' => 'idem-fifteen-accepted',
                'expected_window_opens_at' => $election->voting_opens_at->utc()->toIso8601String(),
                'expected_window_closes_at' => $election->voting_closes_at->utc()->toIso8601String(),
            ])
            ->assertRedirect(route('member.elections.ballot.show', ['election' => $election->id]))
            ->assertSessionHas('status');

        $this->assertSame(1, ElectionVoterParticipation::query()->where('election_id', $election->id)->count());
        $this->assertSame(1, ElectionBallot::query()->where('election_id', $election->id)->count());
        $this->assertSame(15, ElectionBallotSelection::query()->where('election_id', $election->id)->count());

        $participation = ElectionVoterParticipation::query()->firstOrFail();
        $this->assertSame($voterMember->id, $participation->member_id);
        $this->assertSame($voterUser->id, $participation->submitted_by_user_id);
        $this->assertNotSame('', $participation->receipt_reference);

        $ballot = ElectionBallot::query()->firstOrFail();
        $recordedCandidateIds = ElectionBallotSelection::query()
            ->where('election_ballot_id', $ballot->id)
            ->pluck('election_candidate_id')
            ->sort()
            ->values()
            ->all();
        sort($fifteenCandidateIds);
        $this->assertSame($fifteenCandidateIds, $recordedCandidateIds);

        $receiptPage = $this->actingAs($voterUser)
            ->get(route('member.elections.ballot.show', ['election' => $election->id]))
            ->assertOk();

        $props = $receiptPage->viewData('page')['props'];
        $this->assertSame($participation->receipt_reference, $props['participation']['receiptReference']);
        $this->assertSame([], $props['positions']);
        $this->assertStringNotContainsString($ballot->ballot_uuid, json_encode($props, JSON_THROW_ON_ERROR));
        $this->assertIsArray($props['acceptedSelectionSummary']);
        $this->assertSame(15, $props['acceptedSelectionSummary']['totalSelections']);
        $this->assertSame(
            $candidates->take(15)->pluck('display_name')->all(),
            array_column($props['acceptedSelectionSummary']['positions'][0]['candidates'], 'displayName'),
        );

        $this->flushSession();

        $freshSessionProps = $this->actingAs($voterUser)
            ->get(route('member.elections.ballot.show', ['election' => $election->id]))
            ->assertOk()
            ->viewData('page')['props'];

        $this->assertSame($participation->receipt_reference, $freshSessionProps['participation']['receiptReference']);
        $this->assertNull($freshSessionProps['acceptedSelectionSummary']);

        foreach ($candidates->take(15) as $chosenCandidate) {
            $this->assertStringNotContainsString(
                $chosenCandidate->display_name,
                json_encode($freshSessionProps, JSON_THROW_ON_ERROR),
            );
        }
    }

    public function test_rejects_duplicate_candidates_seat_limit_excess_below_minimum_and_invalid_candidates(): void
    {
        [$actor, $election, $positions, $candidates] = $this->seedPreparedRehearsalElection(
            isSyntheticRehearsal: true,
            positionSpecs: [
                ['title' => 'Synthetic President', 'seat_count' => 1, 'candidate_count' => 3],
                ['title' => 'Synthetic Secretary', 'seat_count' => 1, 'candidate_count' => 2],
            ],
            maxSelections: 15,
            minSelections: 1,
        );
        [$otherActor, $otherElection, , $otherCandidates] = $this->seedPreparedRehearsalElection(
            isSyntheticRehearsal: true,
        );

        $presidentPosition = $positions->firstWhere('title', 'Synthetic President');
        $presidentCandidates = $candidates->where('election_position_id', $presidentPosition->id)->values();

        $withdrawnCandidate = ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'election_position_id' => $presidentPosition->id,
            'display_name' => 'Dr. Withdrawn Candidate',
            'status' => ElectionCandidateStatus::Withdrawn,
            'status_changed_at' => CarbonImmutable::now('UTC'),
            'status_change_reason' => 'Withdrawn prior to rehearsal.',
            'status_change_authority_reference' => 'SYN-WITHDRAW-1',
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        $replacedCandidate = ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'election_position_id' => $presidentPosition->id,
            'display_name' => 'Dr. Replaced Candidate',
            'status' => ElectionCandidateStatus::Replaced,
            'replaced_by_candidate_id' => $presidentCandidates[0]->id,
            'status_changed_at' => CarbonImmutable::now('UTC'),
            'status_change_reason' => 'Replaced prior to rehearsal.',
            'status_change_authority_reference' => 'SYN-REPLACE-1',
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        $inactivePosition = ElectionPosition::factory()->create([
            'election_id' => $election->id,
            'title' => 'Synthetic Inactive Seat',
            'seat_count' => 1,
            'is_active' => false,
            'deactivated_at' => CarbonImmutable::now('UTC'),
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);
        $inactivePositionCandidate = ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'election_position_id' => $inactivePosition->id,
            'display_name' => 'Dr. Inactive Seat Candidate',
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        [$voterUser, $voterMember] = $this->createLinkedActiveMemberUser();
        $this->freezeRollWithEntries($election, $actor, [
            ['member' => $voterMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
        ]);

        $confirmUrl = route('member.elections.ballot.confirm', ['election' => $election->id]);

        $this->actingAs($voterUser)
            ->post($confirmUrl, [
                'candidate_ids' => [],
                'idempotency_key' => 'idem-empty-below-min',
            ])
            ->assertSessionHasErrors('candidate_ids');

        $this->actingAs($voterUser)
            ->post($confirmUrl, [
                'candidate_ids' => [$presidentCandidates[0]->id, $presidentCandidates[0]->id],
                'idempotency_key' => 'idem-duplicate-candidate',
            ])
            ->assertSessionHasErrors('candidate_ids');

        $this->actingAs($voterUser)
            ->post($confirmUrl, [
                'candidate_ids' => [$presidentCandidates[0]->id, $presidentCandidates[1]->id],
                'idempotency_key' => 'idem-seat-limit-exceeded',
            ])
            ->assertSessionHasErrors('candidate_ids');

        $this->actingAs($voterUser)
            ->post($confirmUrl, [
                'candidate_ids' => [$otherCandidates->first()->id],
                'idempotency_key' => 'idem-cross-election-candidate',
            ])
            ->assertSessionHasErrors('candidate_ids');

        $this->actingAs($voterUser)
            ->post($confirmUrl, [
                'candidate_ids' => [$withdrawnCandidate->id],
                'idempotency_key' => 'idem-withdrawn-candidate',
            ])
            ->assertSessionHasErrors('candidate_ids');

        $this->actingAs($voterUser)
            ->post($confirmUrl, [
                'candidate_ids' => [$replacedCandidate->id],
                'idempotency_key' => 'idem-replaced-candidate',
            ])
            ->assertSessionHasErrors('candidate_ids');

        $this->actingAs($voterUser)
            ->post($confirmUrl, [
                'candidate_ids' => [$inactivePositionCandidate->id],
                'idempotency_key' => 'idem-inactive-position-candidate',
            ])
            ->assertSessionHasErrors('candidate_ids');

        $this->assertSame(0, ElectionVoterParticipation::query()->count());
        $this->assertSame(0, ElectionBallot::query()->count());
        $this->assertSame(0, ElectionBallotSelection::query()->count());

        $abstentionElection = Election::factory()->create([
            'is_synthetic_rehearsal' => true,
            'preparation_status' => ElectionPreparationStatus::Prepared,
            'prepared_at' => CarbonImmutable::now('UTC'),
            'prepared_by_user_id' => $actor->id,
            'voting_opens_at' => CarbonImmutable::now('UTC')->subHour(),
            'voting_closes_at' => CarbonImmutable::now('UTC')->addHour(),
            'ballot_min_selections' => 0,
            'ballot_max_selections' => 15,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);
        $pos = ElectionPosition::factory()->create([
            'election_id' => $abstentionElection->id,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);
        ElectionCandidate::factory()->create([
            'election_id' => $abstentionElection->id,
            'election_position_id' => $pos->id,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);
        $this->freezeRollWithEntries($abstentionElection, $actor, [
            ['member' => $voterMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
        ]);

        $this->actingAs($voterUser)
            ->post(route('member.elections.ballot.confirm', ['election' => $abstentionElection->id]), [
                'candidate_ids' => [],
                'idempotency_key' => 'idem-explicit-zero-min',
            ])
            ->assertRedirect(route('member.elections.ballot.show', ['election' => $abstentionElection->id]));

        $this->assertSame(1, ElectionVoterParticipation::query()->where('election_id', $abstentionElection->id)->count());
        $this->assertSame(1, ElectionBallot::query()->where('election_id', $abstentionElection->id)->count());
        $this->assertSame(0, ElectionBallotSelection::query()->where('election_id', $abstentionElection->id)->count());
    }

    public function test_denies_ineligible_unlisted_held_removed_closed_inactive_and_non_member_accounts(): void
    {
        [$actor, $election, , $candidates] = $this->seedPreparedRehearsalElection(isSyntheticRehearsal: true);
        $candidateId = $candidates->first()->id;

        [$admittedThenRemovedUser, $admittedThenRemovedMember] = $this->createLinkedActiveMemberUser();
        [$heldUser, $heldMember] = $this->createLinkedActiveMemberUser();
        [$unlistedUser] = $this->createLinkedActiveMemberUser();
        [$inactiveUser, $inactiveMember] = $this->createLinkedActiveMemberUser(MemberStanding::Inactive);
        [$deceasedUser, $deceasedMember] = $this->createLinkedActiveMemberUser(MemberStanding::Deceased);

        $staffOnlyUser = User::factory()->create(['member_id' => null]);
        $staffOnlyUser->grantPermission(Permission::ViewElections);
        $outsiderUser = User::factory()->create(['member_id' => null]);

        $version1 = $this->freezeRollWithEntries($election, $actor, [
            ['member' => $admittedThenRemovedMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
            ['member' => $heldMember, 'status' => ElectionVoterRollEntryStatus::HeldUnresolved],
            ['member' => $inactiveMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
            ['member' => $deceasedMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
        ]);

        $this->freezeRollWithEntries(
            $election,
            $actor,
            [
                ['member' => $admittedThenRemovedMember, 'status' => ElectionVoterRollEntryStatus::Removed],
                ['member' => $heldMember, 'status' => ElectionVoterRollEntryStatus::HeldUnresolved],
                ['member' => $inactiveMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
                ['member' => $deceasedMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
            ],
            versionNumber: 2,
            parentVersion: $version1,
        );

        $confirmUrl = route('member.elections.ballot.confirm', ['election' => $election->id]);

        $this->post($confirmUrl, [
            'candidate_ids' => [$candidateId],
            'idempotency_key' => 'idem-guest',
        ])->assertRedirect(route('login'));

        foreach ([$admittedThenRemovedUser, $heldUser, $unlistedUser, $inactiveUser, $staffOnlyUser, $outsiderUser] as $index => $deniedUser) {
            $this->actingAs($deniedUser)
                ->post($confirmUrl, [
                    'candidate_ids' => [$candidateId],
                    'idempotency_key' => 'idem-denied-'.$index,
                ])
                ->assertForbidden();
        }

        $this->actingAs($deceasedUser)
            ->post($confirmUrl, [
                'candidate_ids' => [$candidateId],
                'idempotency_key' => 'idem-denied-deceased',
            ])
            ->assertRedirect(route('login'));

        try {
            app(ConfirmPrivateBallot::class)->execute(
                actor: $deceasedUser,
                election: $election,
                candidateIds: [$candidateId],
                idempotencyKey: 'idem-denied-deceased-direct',
            );
            $this->fail('Expected AuthorizationException for closed deceased member.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $this->actingAs($unlistedUser)
            ->get(route('member.elections.index'))
            ->assertOk();

        $this->actingAs($staffOnlyUser)
            ->get(route('member.elections.index'))
            ->assertForbidden();

        $this->actingAs($outsiderUser)
            ->get(route('member.elections.ballot.show', ['election' => $election->id]))
            ->assertForbidden();

        $this->assertSame(0, ElectionVoterParticipation::query()->count());
        $this->assertSame(0, ElectionBallot::query()->count());
    }

    public function test_enforces_window_before_open_open_before_close_and_changed_window_with_no_late_grace(): void
    {
        $now = CarbonImmutable::parse('2027-03-14 07:59:00', 'Asia/Manila')->utc();
        $this->travelTo($now);

        try {
            $opensAt = CarbonImmutable::parse('2027-03-14 08:00:00', 'Asia/Manila')->utc();
            $closesAt = CarbonImmutable::parse('2027-03-14 17:00:00', 'Asia/Manila')->utc();

            [$actor, $election, , $candidates] = $this->seedPreparedRehearsalElection(
                isSyntheticRehearsal: true,
                opensAt: $opensAt,
                closesAt: $closesAt,
            );
            [$voterUser, $voterMember] = $this->createLinkedActiveMemberUser();
            $this->freezeRollWithEntries($election, $actor, [
                ['member' => $voterMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
            ]);

            $confirmUrl = route('member.elections.ballot.confirm', ['election' => $election->id]);
            $ballotUrl = route('member.elections.ballot.show', ['election' => $election->id]);

            $this->actingAs($voterUser)
                ->post($confirmUrl, [
                    'candidate_ids' => [$candidates->first()->id],
                    'idempotency_key' => 'idem-before-open',
                ])
                ->assertSessionHasErrors('window');

            $this->travelTo(CarbonImmutable::parse('2027-03-14 16:59:00', 'Asia/Manila')->utc());

            $openPage = $this->actingAs($voterUser)
                ->get($ballotUrl)
                ->assertOk();
            $loadedWindow = $openPage->viewData('page')['props']['window'];
            $this->assertSame('open', $loadedWindow['state']);

            $this->travelTo(CarbonImmutable::parse('2027-03-14 17:00:01', 'Asia/Manila')->utc());

            $this->actingAs($voterUser)
                ->post($confirmUrl, [
                    'candidate_ids' => [$candidates->first()->id],
                    'idempotency_key' => 'idem-open-before-close',
                    'expected_window_opens_at' => $loadedWindow['opensAt'],
                    'expected_window_closes_at' => $loadedWindow['closesAt'],
                ])
                ->assertSessionHasErrors('window');

            $this->travelTo(CarbonImmutable::parse('2027-03-14 10:00:00', 'Asia/Manila')->utc());
            $election->forceFill([
                'voting_closes_at' => CarbonImmutable::parse('2027-03-14 16:00:00', 'Asia/Manila')->utc(),
            ])->save();

            $this->actingAs($voterUser)
                ->post($confirmUrl, [
                    'candidate_ids' => [$candidates->first()->id],
                    'idempotency_key' => 'idem-changed-window-while-open',
                    'expected_window_opens_at' => $loadedWindow['opensAt'],
                    'expected_window_closes_at' => $loadedWindow['closesAt'],
                ])
                ->assertSessionHasErrors('window');

            $election->forceFill([
                'preparation_status' => ElectionPreparationStatus::Draft,
                'prepared_at' => null,
                'prepared_by_user_id' => null,
            ])->save();

            $this->actingAs($voterUser)
                ->post($confirmUrl, [
                    'candidate_ids' => [$candidates->first()->id],
                    'idempotency_key' => 'idem-returned-to-draft',
                ])
                ->assertSessionHasErrors('ballot');

            $this->assertSame(0, ElectionVoterParticipation::query()->count());
            $this->assertSame(0, ElectionBallot::query()->count());
        } finally {
            $this->travelBack();
        }
    }

    public function test_interrupted_ballot_write_rolls_back_atomically_with_zero_partial_ballot_or_participation(): void
    {
        [$actor, $election, , $candidates] = $this->seedPreparedRehearsalElection(
            isSyntheticRehearsal: true,
            positionSpecs: [
                ['title' => 'Synthetic Board', 'seat_count' => 3, 'candidate_count' => 4],
            ],
        );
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
                $ballot = ElectionBallot::query()->create([
                    'election_id' => $election->id,
                    'ballot_uuid' => Str::uuid()->toString(),
                    'submitted_at' => $submittedAt,
                    'created_at' => $submittedAt,
                ]);

                $firstCandidate = $candidates->first();
                if ($firstCandidate instanceof ElectionCandidate) {
                    ElectionBallotSelection::query()->create([
                        'election_id' => $election->id,
                        'election_ballot_id' => $ballot->id,
                        'election_position_id' => $firstCandidate->election_position_id,
                        'election_candidate_id' => $firstCandidate->id,
                        'created_at' => $submittedAt,
                    ]);
                }

                throw new RuntimeException('Simulated write interruption after partial ballot selection write.');
            }
        });

        try {
            $this->withoutExceptionHandling();

            try {
                $this->actingAs($voterUser)
                    ->post(route('member.elections.ballot.confirm', ['election' => $election->id]), [
                        'candidate_ids' => $candidates->take(3)->pluck('id')->all(),
                        'idempotency_key' => 'idem-interrupted-write',
                    ]);
                $this->fail('Expected simulated write interruption exception.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('Simulated write interruption', $exception->getMessage());
            }
        } finally {
            $this->withExceptionHandling();
            $this->app->bind(ElectionBallotStore::class, DatabaseElectionBallotStore::class);
        }

        $this->assertSame(0, ElectionVoterParticipation::query()->count());
        $this->assertSame(0, ElectionBallot::query()->count());
        $this->assertSame(0, ElectionBallotSelection::query()->count());

        $this->actingAs($voterUser)
            ->post(route('member.elections.ballot.confirm', ['election' => $election->id]), [
                'candidate_ids' => $candidates->take(3)->pluck('id')->all(),
                'idempotency_key' => 'idem-interrupted-write',
            ])
            ->assertRedirect(route('member.elections.ballot.show', ['election' => $election->id]));

        $this->assertSame(1, ElectionVoterParticipation::query()->count());
        $this->assertSame(1, ElectionBallot::query()->count());
        $this->assertSame(3, ElectionBallotSelection::query()->count());
    }

    public function test_safe_idempotent_retry_returns_accepted_outcome_once_and_second_distinct_submission_is_rejected(): void
    {
        $opensAt = CarbonImmutable::parse('2027-03-14 08:00:00', 'Asia/Manila')->utc();
        $closesAt = CarbonImmutable::parse('2027-03-14 17:00:00', 'Asia/Manila')->utc();
        $this->travelTo(CarbonImmutable::parse('2027-03-14 10:00:00', 'Asia/Manila')->utc());

        try {
            [$actor, $election, , $candidates] = $this->seedPreparedRehearsalElection(
                isSyntheticRehearsal: true,
                opensAt: $opensAt,
                closesAt: $closesAt,
            );
            [$voterUser, $voterMember] = $this->createLinkedActiveMemberUser();
            $this->freezeRollWithEntries($election, $actor, [
                ['member' => $voterMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
            ]);

            $confirmUrl = route('member.elections.ballot.confirm', ['election' => $election->id]);

            $this->actingAs($voterUser)
                ->post($confirmUrl, [
                    'candidate_ids' => [$candidates[0]->id],
                    'idempotency_key' => 'idem-safe-retry-key',
                ])
                ->assertRedirect(route('member.elections.ballot.show', ['election' => $election->id]))
                ->assertSessionHasNoErrors();

            $originalReceipt = ElectionVoterParticipation::query()->firstOrFail()->receipt_reference;

            $this->travelTo(CarbonImmutable::parse('2027-03-14 17:05:00', 'Asia/Manila')->utc());

            $this->actingAs($voterUser)
                ->post($confirmUrl, [
                    'candidate_ids' => [$candidates[0]->id],
                    'idempotency_key' => 'idem-safe-retry-key',
                ])
                ->assertRedirect(route('member.elections.ballot.show', ['election' => $election->id]))
                ->assertSessionHasNoErrors();

            $this->assertSame(1, ElectionVoterParticipation::query()->count());
            $this->assertSame(1, ElectionBallot::query()->count());
            $this->assertSame(1, ElectionBallotSelection::query()->count());
            $this->assertSame($originalReceipt, ElectionVoterParticipation::query()->firstOrFail()->receipt_reference);

            $this->actingAs($voterUser)
                ->post($confirmUrl, [
                    'candidate_ids' => [$candidates[0]->id],
                    'idempotency_key' => 'idem-second-distinct-key',
                ])
                ->assertSessionHasErrors('ballot');

            $this->assertSame(1, ElectionVoterParticipation::query()->count());
            $this->assertSame(1, ElectionBallot::query()->count());
            $this->assertSame(1, ElectionBallotSelection::query()->count());
        } finally {
            $this->travelBack();
        }
    }

    public function test_staff_responses_other_voters_and_logs_never_expose_named_ballot_selections(): void
    {
        [$actor, $election, , $candidates] = $this->seedPreparedRehearsalElection(isSyntheticRehearsal: true);
        [$voterAUser, $voterAMember] = $this->createLinkedActiveMemberUser();
        [$voterBUser, $voterBMember] = $this->createLinkedActiveMemberUser();

        $this->freezeRollWithEntries($election, $actor, [
            ['member' => $voterAMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
            ['member' => $voterBMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
        ]);

        $chosenCandidate = $candidates->first();
        $chosenCandidate->forceFill(['display_name' => 'Dr. Secret Ballot Sentinel'])->save();

        $testLogHandler = new TestHandler;
        $monolog = Log::getLogger();
        if ($monolog instanceof Logger) {
            $monolog->pushHandler($testLogHandler);
        }

        $this->actingAs($voterAUser)
            ->post(route('member.elections.ballot.confirm', ['election' => $election->id]), [
                'candidate_ids' => [$chosenCandidate->id],
                'idempotency_key' => 'idem-privacy-check',
            ])
            ->assertRedirect(route('member.elections.ballot.show', ['election' => $election->id]));

        $participation = ElectionVoterParticipation::query()->firstOrFail();
        $ballot = ElectionBallot::query()->firstOrFail();

        $voterBResponse = $this->actingAs($voterBUser)
            ->get(route('member.elections.ballot.show', ['election' => $election->id]))
            ->assertOk();
        $voterBJson = json_encode($voterBResponse->viewData('page')['props'], JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($participation->receipt_reference, $voterBJson);
        $this->assertStringNotContainsString($ballot->ballot_uuid, $voterBJson);

        $staffObserver = User::factory()->create(['member_id' => null]);
        $staffObserver->grantPermission(Permission::ViewElections);
        $staffObserver->grantPermission(Permission::ManageElectionSetup);
        $staffObserver->grantPermission(Permission::ManageElectionVoterRoll);

        $staffIndexProps = $this->actingAs($staffObserver)
            ->get(route('staff.elections.index'))
            ->assertOk()
            ->viewData('page')['props'];
        $staffShowProps = $this->actingAs($staffObserver)
            ->get(route('staff.elections.show', ['election' => $election->id]))
            ->assertOk()
            ->viewData('page')['props'];
        $staffRollProps = $this->actingAs($staffObserver)
            ->get(route('staff.elections.voter-roll.show', ['election' => $election->id]))
            ->assertOk()
            ->viewData('page')['props'];

        foreach ([$staffIndexProps, $staffShowProps, $staffRollProps] as $staffProps) {
            $encoded = json_encode($staffProps, JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString($ballot->ballot_uuid, $encoded);
            $this->assertStringNotContainsString($participation->receipt_reference, $encoded);
            $this->assertArrayNotHasKey('ballots', $staffProps);
            $this->assertArrayNotHasKey('ballotSelections', $staffProps);
            $this->assertArrayNotHasKey('participations', $staffProps);
        }

        foreach ($testLogHandler->getRecords() as $record) {
            $serialized = json_encode($record->toArray(), JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('Dr. Secret Ballot Sentinel', $serialized);
            $this->assertStringNotContainsString('candidate_ids', $serialized);
            $this->assertStringNotContainsString($ballot->ballot_uuid, $serialized);
        }
    }

    public function test_confirmed_ballots_coarsen_submitted_and_created_timestamps_to_prevent_participation_timing_correlation(): void
    {
        $opensAt = CarbonImmutable::parse('2026-08-01 09:00:00', 'UTC');
        $closesAt = CarbonImmutable::parse('2026-08-01 12:00:00', 'UTC');

        [$actor, $election, , $candidates] = $this->seedPreparedRehearsalElection(
            isSyntheticRehearsal: true,
            positionSpecs: [
                ['title' => 'Synthetic President', 'seat_count' => 1, 'candidate_count' => 2],
            ],
            opensAt: $opensAt,
            closesAt: $closesAt,
        );
        [$voterOneUser, $voterOneMember] = $this->createLinkedActiveMemberUser();
        [$voterTwoUser, $voterTwoMember] = $this->createLinkedActiveMemberUser();

        $this->freezeRollWithEntries($election, $actor, [
            ['member' => $voterOneMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
            ['member' => $voterTwoMember, 'status' => ElectionVoterRollEntryStatus::Admitted],
        ]);

        try {
            $this->travelTo(CarbonImmutable::parse('2026-08-01 10:17:42.654321', 'UTC'));

            $this->actingAs($voterOneUser)
                ->post(route('member.elections.ballot.confirm', ['election' => $election->id]), [
                    'candidate_ids' => [$candidates[0]->id],
                    'idempotency_key' => 'idem-coarsen-voter-1',
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $this->travelTo(CarbonImmutable::parse('2026-08-01 10:42:19.123456', 'UTC'));

            $this->actingAs($voterTwoUser)
                ->post(route('member.elections.ballot.confirm', ['election' => $election->id]), [
                    'candidate_ids' => [$candidates[1]->id],
                    'idempotency_key' => 'idem-coarsen-voter-2',
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        } finally {
            $this->travelBack();
        }

        $participationOne = ElectionVoterParticipation::query()
            ->where('election_id', $election->id)
            ->where('member_id', $voterOneMember->id)
            ->sole();
        $participationTwo = ElectionVoterParticipation::query()
            ->where('election_id', $election->id)
            ->where('member_id', $voterTwoMember->id)
            ->sole();

        $this->assertSame('2026-08-01T10:17:42+00:00', $participationOne->confirmed_at->utc()->toIso8601String());
        $this->assertSame('2026-08-01T10:42:19+00:00', $participationTwo->confirmed_at->utc()->toIso8601String());

        $ballots = ElectionBallot::query()
            ->with('selections')
            ->where('election_id', $election->id)
            ->get();

        $this->assertCount(2, $ballots);

        foreach ($ballots as $ballot) {
            $this->assertSame('2026-08-01T10:00:00+00:00', $ballot->submitted_at->utc()->toIso8601String());
            $this->assertSame(0, $ballot->submitted_at->utc()->minute);
            $this->assertSame(0, $ballot->submitted_at->utc()->second);
            $this->assertSame(0, $ballot->submitted_at->utc()->microsecond);
            $this->assertSame('2026-08-01T10:00:00+00:00', $ballot->created_at->utc()->toIso8601String());
            $this->assertNotSame(
                $participationOne->confirmed_at->utc()->format('Y-m-d H:i:s.u'),
                $ballot->submitted_at->utc()->format('Y-m-d H:i:s.u'),
            );
            $this->assertNotSame(
                $participationTwo->confirmed_at->utc()->format('Y-m-d H:i:s.u'),
                $ballot->submitted_at->utc()->format('Y-m-d H:i:s.u'),
            );

            foreach ($ballot->selections as $selection) {
                $this->assertSame('2026-08-01T10:00:00+00:00', $selection->created_at->utc()->toIso8601String());
            }
        }
    }

    /**
     * @param  list<array{title: string, seat_count: int, candidate_count: int}>  $positionSpecs
     * @return array{0: User, 1: Election, 2: Collection<int, ElectionPosition>, 3: Collection<int, ElectionCandidate>}
     */
    private function seedPreparedRehearsalElection(
        bool $isSyntheticRehearsal = true,
        array $positionSpecs = [
            ['title' => 'Synthetic President', 'seat_count' => 1, 'candidate_count' => 2],
            ['title' => 'Synthetic Vice President', 'seat_count' => 1, 'candidate_count' => 2],
        ],
        int $maxSelections = 15,
        int $minSelections = 1,
        ?CarbonImmutable $opensAt = null,
        ?CarbonImmutable $closesAt = null,
    ): array {
        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::ViewElections);
        $actor->grantPermission(Permission::ManageElectionSetup);
        $actor->grantPermission(Permission::ManageElectionVoterRoll);

        $now = CarbonImmutable::now('UTC');
        $election = Election::factory()->create([
            'is_synthetic_rehearsal' => $isSyntheticRehearsal,
            'preparation_status' => ElectionPreparationStatus::Prepared,
            'voting_status' => ElectionVotingStatus::Disabled,
            'prepared_at' => $now,
            'prepared_by_user_id' => $actor->id,
            'voting_opens_at' => $opensAt ?? $now->subHour(),
            'voting_closes_at' => $closesAt ?? $now->addHour(),
            'ballot_max_selections' => $maxSelections,
            'ballot_min_selections' => $minSelections,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        $positions = collect();
        $candidates = collect();

        foreach ($positionSpecs as $positionIndex => $spec) {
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

            for ($i = 1; $i <= $spec['candidate_count']; $i++) {
                $candidate = ElectionCandidate::factory()->create([
                    'election_id' => $election->id,
                    'election_position_id' => $position->id,
                    'display_name' => sprintf('Dr. %s Candidate %02d', $spec['title'], $i),
                    'sort_order' => $i,
                    'status' => ElectionCandidateStatus::Active,
                    'created_by_user_id' => $actor->id,
                    'updated_by_user_id' => $actor->id,
                ]);
                $candidates->push($candidate);
            }
        }

        return [$actor, $election, $positions, $candidates];
    }

    /**
     * @return array{0: User, 1: Member}
     */
    private function createLinkedActiveMemberUser(MemberStanding $standing = MemberStanding::Active): array
    {
        $member = Member::factory()->create([
            'standing' => $standing,
            'closed_at' => $standing->isClosed() ? CarbonImmutable::now('UTC') : null,
            'closure_reason' => $standing->isClosed() ? 'Synthetic deceased closure' : null,
            'closure_approval_reference' => $standing->isClosed() ? 'SYN-CLOSE-1' : null,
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
    private function freezeRollWithEntries(
        Election $election,
        User $actor,
        array $entries,
        int $versionNumber = 1,
        ?ElectionVoterRollVersion $parentVersion = null,
    ): ElectionVoterRollVersion {
        if ($parentVersion !== null) {
            $parentVersion->forceFill(['is_current' => false])->save();
        }

        $version = ElectionVoterRollVersion::factory()->create([
            'election_id' => $election->id,
            'version_number' => $versionNumber,
            'status' => ElectionVoterRollVersionStatus::Draft,
            'is_current' => false,
            'parent_version_id' => $parentVersion?->id,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        $admittedCount = 0;
        $heldCount = 0;
        $removedCount = 0;

        foreach ($entries as $item) {
            $status = $item['status'];
            $basis = match ($status) {
                ElectionVoterRollEntryStatus::Admitted => ElectionVoterRollAdmissionBasis::ApprovedRollList,
                ElectionVoterRollEntryStatus::HeldUnresolved => ElectionVoterRollAdmissionBasis::DisputedEligibility,
                ElectionVoterRollEntryStatus::Removed => ElectionVoterRollAdmissionBasis::RemovedFromRoll,
            };

            ElectionVoterRollEntry::factory()->create([
                'election_id' => $election->id,
                'election_voter_roll_version_id' => $version->id,
                'member_id' => $item['member']->id,
                'entry_status' => $status,
                'admission_basis' => $basis,
                'grants_roll_eligibility' => $status === ElectionVoterRollEntryStatus::Admitted,
                'change_reason' => $status === ElectionVoterRollEntryStatus::Admitted ? null : 'Synthetic test roll decision.',
                'recorded_by_user_id' => $actor->id,
                'updated_by_user_id' => $actor->id,
            ]);

            if ($status === ElectionVoterRollEntryStatus::Admitted) {
                $admittedCount++;
            } elseif ($status === ElectionVoterRollEntryStatus::HeldUnresolved) {
                $heldCount++;
            } else {
                $removedCount++;
            }
        }

        $version->forceFill([
            'status' => ElectionVoterRollVersionStatus::Frozen,
            'is_current' => true,
            'frozen_at' => CarbonImmutable::now('UTC'),
            'frozen_by_user_id' => $actor->id,
            'effective_changes_snapshot' => [
                'parent_version_number' => $parentVersion?->version_number,
                'admitted_count' => $admittedCount,
                'carried_forward_count' => 0,
                'newly_admitted_count' => $admittedCount,
                'exempt_count' => 0,
                'removed_count' => $removedCount,
                'held_unresolved_count' => $heldCount,
            ],
        ])->save();

        return $version;
    }
}
