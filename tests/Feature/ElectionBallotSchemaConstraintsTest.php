<?php

namespace Tests\Feature;

use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\ElectionVoterRollVersionStatus;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollVersion;
use App\Models\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ElectionBallotSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_elections_rehearsal_columns_preserve_disabled_live_voting_and_enforce_selection_bounds(): void
    {
        $election = Election::factory()->create();

        $this->assertFalse($election->is_synthetic_rehearsal);
        $this->assertSame(15, $election->ballot_max_selections);
        $this->assertSame(1, $election->ballot_min_selections);
        $this->assertSame('disabled', $election->voting_status->value);

        $this->assertQueryFails(
            static fn (): int => DB::table('elections')->where('id', $election->id)->update(['voting_status' => 'open']),
            'Expected voting_status disabled check constraint to reject non-disabled value.',
        );

        $this->assertQueryFails(
            static fn (): int => DB::table('elections')->where('id', $election->id)->update(['ballot_max_selections' => 0]),
            'Expected ballot_max_selections check constraint to reject 0.',
        );

        $this->assertQueryFails(
            static fn (): int => DB::table('elections')->where('id', $election->id)->update([
                'ballot_min_selections' => 16,
                'ballot_max_selections' => 15,
            ]),
            'Expected ballot_min_selections <= ballot_max_selections check constraint to reject min > max.',
        );
    }

    public function test_participation_and_ballot_tables_strictly_separate_voter_identity_from_ballot_choices(): void
    {
        $participationColumns = Schema::getColumnListing('election_voter_participations');
        $ballotColumns = Schema::getColumnListing('election_ballots');
        $selectionColumns = Schema::getColumnListing('election_ballot_selections');

        $this->assertNotContains('election_ballot_id', $participationColumns);
        $this->assertNotContains('ballot_id', $participationColumns);
        $this->assertNotContains('ballot_uuid', $participationColumns);
        $this->assertNotContains('selections', $participationColumns);
        $this->assertNotContains('selection_count', $participationColumns);

        $this->assertNotContains('member_id', $ballotColumns);
        $this->assertNotContains('user_id', $ballotColumns);
        $this->assertNotContains('submitted_by_user_id', $ballotColumns);
        $this->assertNotContains('participation_id', $ballotColumns);
        $this->assertNotContains('voter_roll_entry_id', $ballotColumns);
        $this->assertNotContains('receipt_reference', $ballotColumns);
        $this->assertNotContains('idempotency_key', $ballotColumns);

        $this->assertNotContains('member_id', $selectionColumns);
        $this->assertNotContains('user_id', $selectionColumns);
        $this->assertNotContains('participation_id', $selectionColumns);
        $this->assertNotContains('voter_roll_entry_id', $selectionColumns);
        $this->assertNotContains('receipt_reference', $selectionColumns);
    }

    public function test_participation_enforces_single_vote_per_member_same_election_roll_scope_and_immutability(): void
    {
        $actor = User::factory()->create();
        $member = Member::factory()->create();
        $electionA = Election::factory()->create(['created_by_user_id' => $actor->id, 'updated_by_user_id' => $actor->id]);
        $electionB = Election::factory()->create(['created_by_user_id' => $actor->id, 'updated_by_user_id' => $actor->id]);

        $versionA = $this->createDraftVersion($electionA, $actor);
        $entryA = $this->createAdmittedEntryAndFreeze($electionA, $versionA, $member, $actor);

        $versionB = $this->createDraftVersion($electionB, $actor);
        $entryB = $this->createAdmittedEntryAndFreeze($electionB, $versionB, $member, $actor);

        $now = CarbonImmutable::now('UTC');

        $this->assertQueryFails(
            static fn (): bool => DB::table('election_voter_participations')->insert([
                'election_id' => $electionA->id,
                'member_id' => $member->id,
                'voter_roll_version_id' => $versionB->id,
                'voter_roll_entry_id' => $entryB->id,
                'submitted_by_user_id' => $actor->id,
                'confirmed_at' => $now,
                'receipt_reference' => 'SYN-RCPT-CROSS-0001',
                'idempotency_key' => 'idem-cross-1',
                'created_at' => $now,
            ]),
            'Expected composite same-election FK to reject cross-election roll version/entry.',
        );

        $participationId = DB::table('election_voter_participations')->insertGetId([
            'election_id' => $electionA->id,
            'member_id' => $member->id,
            'voter_roll_version_id' => $versionA->id,
            'voter_roll_entry_id' => $entryA->id,
            'submitted_by_user_id' => $actor->id,
            'confirmed_at' => $now,
            'receipt_reference' => 'SYN-RCPT-UNIQUE-0001',
            'idempotency_key' => 'idem-unique-1',
            'created_at' => $now,
        ]);

        $this->assertQueryFails(
            static fn (): bool => DB::table('election_voter_participations')->insert([
                'election_id' => $electionA->id,
                'member_id' => $member->id,
                'voter_roll_version_id' => $versionA->id,
                'voter_roll_entry_id' => $entryA->id,
                'submitted_by_user_id' => $actor->id,
                'confirmed_at' => $now,
                'receipt_reference' => 'SYN-RCPT-UNIQUE-0002',
                'idempotency_key' => 'idem-unique-2',
                'created_at' => $now,
            ]),
            'Expected unique (election_id, member_id) constraint to reject second participation.',
        );

        $this->assertQueryFails(
            static fn (): int => DB::table('election_voter_participations')
                ->where('id', $participationId)
                ->update(['receipt_reference' => 'SYN-RCPT-TAMPERED']),
            'Expected immutability trigger to reject participation update.',
        );

        $this->assertQueryFails(
            static fn (): int => DB::table('election_voter_participations')
                ->where('id', $participationId)
                ->delete(),
            'Expected immutability trigger to reject participation deletion.',
        );
    }

    public function test_ballots_and_selections_enforce_same_election_scope_no_duplicate_candidates_and_immutability(): void
    {
        $actor = User::factory()->create();
        $electionA = Election::factory()->create(['created_by_user_id' => $actor->id, 'updated_by_user_id' => $actor->id]);
        $electionB = Election::factory()->create(['created_by_user_id' => $actor->id, 'updated_by_user_id' => $actor->id]);

        $positionA = ElectionPosition::factory()->create([
            'election_id' => $electionA->id,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);
        $candidateA = ElectionCandidate::factory()->create([
            'election_id' => $electionA->id,
            'election_position_id' => $positionA->id,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        $positionB = ElectionPosition::factory()->create([
            'election_id' => $electionB->id,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);
        $candidateB = ElectionCandidate::factory()->create([
            'election_id' => $electionB->id,
            'election_position_id' => $positionB->id,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        $now = CarbonImmutable::now('UTC');
        $ballotId = DB::table('election_ballots')->insertGetId([
            'election_id' => $electionA->id,
            'ballot_uuid' => Str::uuid()->toString(),
            'submitted_at' => $now,
            'created_at' => $now,
        ]);

        $this->assertQueryFails(
            static fn (): bool => DB::table('election_ballot_selections')->insert([
                'election_id' => $electionA->id,
                'election_ballot_id' => $ballotId,
                'election_position_id' => $positionB->id,
                'election_candidate_id' => $candidateB->id,
                'created_at' => $now,
            ]),
            'Expected composite same-election FK to reject cross-election candidate selection.',
        );

        $selectionId = DB::table('election_ballot_selections')->insertGetId([
            'election_id' => $electionA->id,
            'election_ballot_id' => $ballotId,
            'election_position_id' => $positionA->id,
            'election_candidate_id' => $candidateA->id,
            'created_at' => $now,
        ]);

        $this->assertQueryFails(
            static fn (): bool => DB::table('election_ballot_selections')->insert([
                'election_id' => $electionA->id,
                'election_ballot_id' => $ballotId,
                'election_position_id' => $positionA->id,
                'election_candidate_id' => $candidateA->id,
                'created_at' => $now,
            ]),
            'Expected unique (election_ballot_id, election_candidate_id) constraint to reject duplicate candidate.',
        );

        $this->assertQueryFails(
            static fn (): int => DB::table('election_ballots')
                ->where('id', $ballotId)
                ->update(['submitted_at' => $now->addMinute()]),
            'Expected immutability trigger to reject ballot update.',
        );

        $this->assertQueryFails(
            static fn (): int => DB::table('election_ballots')
                ->where('id', $ballotId)
                ->delete(),
            'Expected immutability trigger to reject ballot deletion.',
        );

        $this->assertQueryFails(
            static fn (): int => DB::table('election_ballot_selections')
                ->where('id', $selectionId)
                ->update(['election_candidate_id' => $candidateA->id]),
            'Expected immutability trigger to reject selection update.',
        );

        $this->assertQueryFails(
            static fn (): int => DB::table('election_ballot_selections')
                ->where('id', $selectionId)
                ->delete(),
            'Expected immutability trigger to reject selection deletion.',
        );
    }

    private function assertQueryFails(callable $operation, string $message): void
    {
        try {
            DB::transaction(static function () use ($operation): void {
                $operation();
            });
            $this->fail($message);
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    private function createDraftVersion(Election $election, User $actor): ElectionVoterRollVersion
    {
        return ElectionVoterRollVersion::factory()->create([
            'election_id' => $election->id,
            'version_number' => 1,
            'status' => ElectionVoterRollVersionStatus::Draft,
            'is_current' => false,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);
    }

    private function createAdmittedEntryAndFreeze(
        Election $election,
        ElectionVoterRollVersion $version,
        Member $member,
        User $actor,
    ): ElectionVoterRollEntry {
        $entry = ElectionVoterRollEntry::factory()->create([
            'election_id' => $election->id,
            'election_voter_roll_version_id' => $version->id,
            'member_id' => $member->id,
            'entry_status' => ElectionVoterRollEntryStatus::Admitted,
            'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList,
            'grants_roll_eligibility' => true,
            'recorded_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        $version->forceFill([
            'status' => ElectionVoterRollVersionStatus::Frozen,
            'is_current' => true,
            'frozen_at' => CarbonImmutable::now('UTC'),
            'frozen_by_user_id' => $actor->id,
            'effective_changes_snapshot' => [
                'parent_version_number' => null,
                'admitted_count' => 1,
                'carried_forward_count' => 0,
                'newly_admitted_count' => 1,
                'exempt_count' => 0,
                'removed_count' => 0,
                'held_unresolved_count' => 0,
            ],
        ])->save();

        return $entry;
    }
}
