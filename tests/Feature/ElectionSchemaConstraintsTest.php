<?php

namespace Tests\Feature;

use App\Enums\ElectionCandidateStatus;
use App\Enums\ElectionPreparationStatus;
use App\Enums\ElectionSetupEventType;
use App\Enums\ElectionVotingStatus;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\ElectionSetupEvent;
use App\Models\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class ElectionSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_allows_two_distinct_elections_sharing_same_year_and_voting_date_with_independent_positions_and_candidates(): void
    {
        $operator = User::factory()->create();
        $member = Member::factory()->create();

        $opensAt = CarbonImmutable::parse('2027-03-14 08:00:00', 'Asia/Manila')->utc();
        $closesAt = CarbonImmutable::parse('2027-03-14 17:00:00', 'Asia/Manila')->utc();

        $localElection = Election::factory()->create([
            'election_code' => 'SYN-2027-LOCAL',
            'title' => 'Synthetic Local Election 2027',
            'scope_label' => 'Synthetic Chapter Scope',
            'voting_opens_at' => $opensAt,
            'voting_closes_at' => $closesAt,
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $nationalElection = Election::factory()->create([
            'election_code' => 'SYN-2027-NATIONAL',
            'title' => 'Synthetic National Election 2027',
            'scope_label' => 'Synthetic National Scope',
            'voting_opens_at' => $opensAt,
            'voting_closes_at' => $closesAt,
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $localPresident = ElectionPosition::factory()->create([
            'election_id' => $localElection->id,
            'title' => 'President',
            'seat_count' => 1,
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $nationalPresident = ElectionPosition::factory()->create([
            'election_id' => $nationalElection->id,
            'title' => 'President',
            'seat_count' => 1,
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $localCandidate = ElectionCandidate::factory()->create([
            'election_id' => $localElection->id,
            'election_position_id' => $localPresident->id,
            'member_id' => $member->id,
            'display_name' => $member->fullName(),
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $nationalCandidate = ElectionCandidate::factory()->create([
            'election_id' => $nationalElection->id,
            'election_position_id' => $nationalPresident->id,
            'member_id' => $member->id,
            'display_name' => $member->fullName(),
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $this->assertNotSame($localElection->id, $nationalElection->id);
        $this->assertSame(ElectionPreparationStatus::Draft, $localElection->preparation_status);
        $this->assertSame(ElectionVotingStatus::Disabled, $localElection->voting_status);
        $this->assertSame(ElectionVotingStatus::Disabled, $nationalElection->voting_status);
        $this->assertNotSame($localCandidate->id, $nationalCandidate->id);
        $this->assertSame($localElection->id, $localCandidate->election_id);
        $this->assertSame($nationalElection->id, $nationalCandidate->election_id);
    }

    public function test_database_constraints_reject_duplicate_code_invalid_window_and_enabled_voting_status(): void
    {
        $operator = User::factory()->create();

        Election::factory()->create([
            'election_code' => 'SYN-2027-ALPHA',
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        try {
            DB::transaction(static function () use ($operator): void {
                DB::table('elections')->insert([
                    'election_code' => '  syn-2027-alpha  ',
                    'title' => 'Duplicate Code Election',
                    'scope_label' => null,
                    'authority_source' => 'Synthetic Authority',
                    'authority_reference' => 'SYN-AUTH-01',
                    'setup_notes' => null,
                    'voting_opens_at' => '2027-03-14 00:00:00+00',
                    'voting_closes_at' => '2027-03-14 09:00:00+00',
                    'preparation_status' => ElectionPreparationStatus::Draft->value,
                    'voting_status' => ElectionVotingStatus::Disabled->value,
                    'prepared_at' => null,
                    'prepared_by_user_id' => null,
                    'created_by_user_id' => $operator->id,
                    'updated_by_user_id' => $operator->id,
                    'created_at' => now()->utc(),
                    'updated_at' => now()->utc(),
                ]);
            });
            $this->fail('Expected QueryException for case-insensitive duplicate election_code.');
        } catch (QueryException $exception) {
            $this->assertSame('23505', (string) $exception->getCode());
        }

        try {
            DB::transaction(static function () use ($operator): void {
                DB::table('elections')->insert([
                    'election_code' => 'SYN-2027-BAD-WINDOW',
                    'title' => 'Invalid Window Election',
                    'scope_label' => null,
                    'authority_source' => 'Synthetic Authority',
                    'authority_reference' => 'SYN-AUTH-02',
                    'setup_notes' => null,
                    'voting_opens_at' => '2027-03-14 09:00:00+00',
                    'voting_closes_at' => '2027-03-14 09:00:00+00',
                    'preparation_status' => ElectionPreparationStatus::Draft->value,
                    'voting_status' => ElectionVotingStatus::Disabled->value,
                    'prepared_at' => null,
                    'prepared_by_user_id' => null,
                    'created_by_user_id' => $operator->id,
                    'updated_by_user_id' => $operator->id,
                    'created_at' => now()->utc(),
                    'updated_at' => now()->utc(),
                ]);
            });
            $this->fail('Expected QueryException for equal voting_opens_at and voting_closes_at.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }

        try {
            DB::transaction(static function () use ($operator): void {
                DB::table('elections')->insert([
                    'election_code' => 'SYN-2027-LIVE-BLOCKED',
                    'title' => 'Blocked Live Voting Election',
                    'scope_label' => null,
                    'authority_source' => 'Synthetic Authority',
                    'authority_reference' => 'SYN-AUTH-03',
                    'setup_notes' => null,
                    'voting_opens_at' => '2027-03-14 00:00:00+00',
                    'voting_closes_at' => '2027-03-14 09:00:00+00',
                    'preparation_status' => ElectionPreparationStatus::Draft->value,
                    'voting_status' => 'open',
                    'prepared_at' => null,
                    'prepared_by_user_id' => null,
                    'created_by_user_id' => $operator->id,
                    'updated_by_user_id' => $operator->id,
                    'created_at' => now()->utc(),
                    'updated_at' => now()->utc(),
                ]);
            });
            $this->fail('Expected QueryException for non-disabled voting_status.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }

        try {
            DB::transaction(static function () use ($operator): void {
                DB::table('elections')->insert([
                    'election_code' => 'SYN-2027-BAD-PREP',
                    'title' => 'Prepared Without Metadata Election',
                    'scope_label' => null,
                    'authority_source' => 'Synthetic Authority',
                    'authority_reference' => 'SYN-AUTH-04',
                    'setup_notes' => null,
                    'voting_opens_at' => '2027-03-14 00:00:00+00',
                    'voting_closes_at' => '2027-03-14 09:00:00+00',
                    'preparation_status' => ElectionPreparationStatus::Prepared->value,
                    'voting_status' => ElectionVotingStatus::Disabled->value,
                    'prepared_at' => null,
                    'prepared_by_user_id' => null,
                    'created_by_user_id' => $operator->id,
                    'updated_by_user_id' => $operator->id,
                    'created_at' => now()->utc(),
                    'updated_at' => now()->utc(),
                ]);
            });
            $this->fail('Expected QueryException for prepared election missing prepared_at and prepared_by_user_id.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }
    }

    public function test_composite_foreign_keys_block_cross_election_candidates_and_cross_scope_replacements(): void
    {
        $operator = User::factory()->create();

        $electionA = Election::factory()->create([
            'election_code' => 'SYN-2027-ELECTION-A',
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $electionB = Election::factory()->create([
            'election_code' => 'SYN-2027-ELECTION-B',
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $positionA1 = ElectionPosition::factory()->create([
            'election_id' => $electionA->id,
            'title' => 'Secretary',
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $positionA2 = ElectionPosition::factory()->create([
            'election_id' => $electionA->id,
            'title' => 'Treasurer',
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $positionB1 = ElectionPosition::factory()->create([
            'election_id' => $electionB->id,
            'title' => 'Secretary',
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $candidateA1 = ElectionCandidate::factory()->create([
            'election_id' => $electionA->id,
            'election_position_id' => $positionA1->id,
            'display_name' => 'Dr. Candidate A1',
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $candidateA2 = ElectionCandidate::factory()->create([
            'election_id' => $electionA->id,
            'election_position_id' => $positionA2->id,
            'display_name' => 'Dr. Candidate A2',
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $candidateB1 = ElectionCandidate::factory()->create([
            'election_id' => $electionB->id,
            'election_position_id' => $positionB1->id,
            'display_name' => 'Dr. Candidate B1',
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        try {
            DB::transaction(static function () use ($electionB, $positionA1, $operator): void {
                DB::table('election_candidates')->insert([
                    'election_id' => $electionB->id,
                    'election_position_id' => $positionA1->id,
                    'member_id' => null,
                    'display_name' => 'Cross Election Candidate',
                    'candidate_code' => null,
                    'status' => ElectionCandidateStatus::Active->value,
                    'replaced_by_candidate_id' => null,
                    'sort_order' => 0,
                    'approval_source' => 'Synthetic Authority',
                    'approval_reference' => 'SYN-CROSS-01',
                    'status_changed_at' => null,
                    'status_change_reason' => null,
                    'status_change_authority_reference' => null,
                    'created_by_user_id' => $operator->id,
                    'updated_by_user_id' => $operator->id,
                    'created_at' => now()->utc(),
                    'updated_at' => now()->utc(),
                ]);
            });
            $this->fail('Expected QueryException for candidate referencing a position in another election.');
        } catch (QueryException $exception) {
            $this->assertSame('23503', (string) $exception->getCode());
        }

        try {
            DB::transaction(static function () use ($candidateA1, $candidateB1): void {
                DB::table('election_candidates')
                    ->where('id', $candidateA1->id)
                    ->update([
                        'status' => ElectionCandidateStatus::Replaced->value,
                        'replaced_by_candidate_id' => $candidateB1->id,
                        'status_changed_at' => now()->utc(),
                        'status_change_reason' => 'Cross-election replacement attempt.',
                        'status_change_authority_reference' => 'SYN-REPLACE-CROSS',
                    ]);
            });
            $this->fail('Expected QueryException for cross-election candidate replacement.');
        } catch (QueryException $exception) {
            $this->assertSame('23503', (string) $exception->getCode());
        }

        try {
            DB::transaction(static function () use ($candidateA1, $candidateA2): void {
                DB::table('election_candidates')
                    ->where('id', $candidateA1->id)
                    ->update([
                        'status' => ElectionCandidateStatus::Replaced->value,
                        'replaced_by_candidate_id' => $candidateA2->id,
                        'status_changed_at' => now()->utc(),
                        'status_change_reason' => 'Cross-position replacement attempt.',
                        'status_change_authority_reference' => 'SYN-REPLACE-POS',
                    ]);
            });
            $this->fail('Expected QueryException for cross-position candidate replacement.');
        } catch (QueryException $exception) {
            $this->assertSame('23503', (string) $exception->getCode());
        }

        try {
            DB::transaction(static function () use ($candidateA1): void {
                DB::table('election_candidates')
                    ->where('id', $candidateA1->id)
                    ->update([
                        'status' => ElectionCandidateStatus::Replaced->value,
                        'replaced_by_candidate_id' => $candidateA1->id,
                        'status_changed_at' => now()->utc(),
                        'status_change_reason' => 'Self-replacement attempt.',
                        'status_change_authority_reference' => 'SYN-REPLACE-SELF',
                    ]);
            });
            $this->fail('Expected QueryException for self-replacing candidate.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }
    }

    public function test_election_setup_events_are_immutable_and_enforce_non_blank_authority_reference(): void
    {
        $operator = User::factory()->create();
        $election = Election::factory()->create([
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $event = ElectionSetupEvent::query()->create([
            'election_id' => $election->id,
            'actor_user_id' => $operator->id,
            'event_type' => ElectionSetupEventType::ElectionCreated,
            'subject_type' => 'election',
            'subject_id' => $election->id,
            'occurred_at' => CarbonImmutable::parse('2027-02-01T08:00:00Z'),
            'authority_reference' => 'SYN-COMELEC-2027-01',
            'change_reason' => null,
            'before_snapshot' => null,
            'after_snapshot' => [
                'election_code' => $election->election_code,
                'title' => $election->title,
            ],
        ]);

        $fresh = ElectionSetupEvent::query()->findOrFail($event->id);

        try {
            $fresh->update(['authority_reference' => 'MUTATED-REF']);
            $this->fail('Expected LogicException when attempting to update an immutable election setup event.');
        } catch (LogicException) {
            $this->assertSame('SYN-COMELEC-2027-01', $fresh->fresh()?->authority_reference);
        }

        try {
            $fresh->delete();
            $this->fail('Expected LogicException when attempting to delete an immutable election setup event.');
        } catch (LogicException) {
            $this->assertNotNull($fresh->fresh());
        }

        try {
            DB::transaction(static function () use ($election, $operator): void {
                DB::table('election_setup_events')->insert([
                    'election_id' => $election->id,
                    'actor_user_id' => $operator->id,
                    'event_type' => ElectionSetupEventType::ElectionUpdated->value,
                    'subject_type' => 'election',
                    'subject_id' => $election->id,
                    'occurred_at' => now()->utc(),
                    'authority_reference' => '   ',
                    'change_reason' => 'Attempted blank authority.',
                    'before_snapshot' => null,
                    'after_snapshot' => json_encode(['title' => 'Updated']),
                ]);
            });
            $this->fail('Expected QueryException for blank authority_reference on setup event.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }
    }
}
