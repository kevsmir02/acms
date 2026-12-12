<?php

namespace Tests\Feature;

use App\Enums\ElectionVoterContactChannelStatus;
use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\ElectionVoterRollEventType;
use App\Enums\ElectionVoterRollVersionStatus;
use App\Models\Election;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollEvent;
use App\Models\ElectionVoterRollVersion;
use App\Models\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class ElectionVoterRollSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_allows_distinct_voter_rolls_across_two_elections_sharing_same_year_and_date(): void
    {
        $operator = User::factory()->create();
        $member = Member::factory()->create();

        $opensAt = CarbonImmutable::parse('2027-03-14 08:00:00', 'Asia/Manila')->utc();
        $closesAt = CarbonImmutable::parse('2027-03-14 17:00:00', 'Asia/Manila')->utc();

        $localElection = Election::factory()->create([
            'election_code' => 'SYN-2027-ROLL-LOCAL',
            'voting_opens_at' => $opensAt,
            'voting_closes_at' => $closesAt,
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $nationalElection = Election::factory()->create([
            'election_code' => 'SYN-2027-ROLL-NATIONAL',
            'voting_opens_at' => $opensAt,
            'voting_closes_at' => $closesAt,
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $localV1 = ElectionVoterRollVersion::factory()->create([
            'election_id' => $localElection->id,
            'version_number' => 1,
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $nationalV1 = ElectionVoterRollVersion::factory()->create([
            'election_id' => $nationalElection->id,
            'version_number' => 1,
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $localEntry = ElectionVoterRollEntry::factory()->create([
            'election_id' => $localElection->id,
            'election_voter_roll_version_id' => $localV1->id,
            'member_id' => $member->id,
            'recorded_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $nationalEntry = ElectionVoterRollEntry::factory()->create([
            'election_id' => $nationalElection->id,
            'election_voter_roll_version_id' => $nationalV1->id,
            'member_id' => $member->id,
            'recorded_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $this->assertNotSame($localV1->id, $nationalV1->id);
        $this->assertNotSame($localEntry->id, $nationalEntry->id);
        $this->assertTrue($localEntry->grants_roll_eligibility);
        $this->assertTrue($nationalEntry->grants_roll_eligibility);
    }

    public function test_database_constraints_enforce_at_most_once_admitted_member_and_entry_invariants(): void
    {
        $operator = User::factory()->create();
        $member = Member::factory()->create();
        $election = Election::factory()->create([
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $version = ElectionVoterRollVersion::factory()->create([
            'election_id' => $election->id,
            'version_number' => 1,
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        ElectionVoterRollEntry::factory()->create([
            'election_id' => $election->id,
            'election_voter_roll_version_id' => $version->id,
            'member_id' => $member->id,
            'entry_status' => ElectionVoterRollEntryStatus::Admitted,
            'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList,
            'grants_roll_eligibility' => true,
            'recorded_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        try {
            DB::transaction(static function () use ($election, $version, $member, $operator): void {
                DB::table('election_voter_roll_entries')->insert([
                    'election_id' => $election->id,
                    'election_voter_roll_version_id' => $version->id,
                    'member_id' => $member->id,
                    'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
                    'admission_basis' => ElectionVoterRollAdmissionBasis::NewlyAdmitted->value,
                    'grants_roll_eligibility' => true,
                    'source_reference' => 'SYN-ROLL-DUP-02',
                    'authority_reference' => 'SYN-LCOM-2027-01',
                    'contact_channel_status' => ElectionVoterContactChannelStatus::NotAssessed->value,
                    'recorded_by_user_id' => $operator->id,
                    'updated_by_user_id' => $operator->id,
                    'created_at' => now()->utc(),
                    'updated_at' => now()->utc(),
                ]);
            });
            $this->fail('Expected QueryException for duplicate admitted member in same roll version.');
        } catch (QueryException $exception) {
            $this->assertSame('23505', (string) $exception->getCode());
        }

        $duplicateHold = ElectionVoterRollEntry::factory()->create([
            'election_id' => $election->id,
            'election_voter_roll_version_id' => $version->id,
            'member_id' => $member->id,
            'entry_status' => ElectionVoterRollEntryStatus::HeldUnresolved,
            'admission_basis' => ElectionVoterRollAdmissionBasis::DuplicateIdentity,
            'grants_roll_eligibility' => false,
            'source_reference' => 'SYN-ROLL-DUP-HOLD-01',
            'authority_reference' => 'SYN-LCOM-2027-01',
            'change_reason' => 'Duplicate row appeared in source spreadsheet and is preserved as held without access.',
            'recorded_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $this->assertFalse($duplicateHold->grants_roll_eligibility);

        $otherMember = Member::factory()->create();

        try {
            DB::transaction(static function () use ($election, $version, $otherMember, $operator): void {
                DB::table('election_voter_roll_entries')->insert([
                    'election_id' => $election->id,
                    'election_voter_roll_version_id' => $version->id,
                    'member_id' => $otherMember->id,
                    'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
                    'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedExempt->value,
                    'grants_roll_eligibility' => true,
                    'source_reference' => 'SYN-ROLL-EXEMPT-BAD',
                    'authority_reference' => 'SYN-LCOM-2027-01',
                    'contact_channel_status' => ElectionVoterContactChannelStatus::NotAssessed->value,
                    'exception_evidence' => null,
                    'exception_authority_reference' => null,
                    'recorded_by_user_id' => $operator->id,
                    'updated_by_user_id' => $operator->id,
                    'created_at' => now()->utc(),
                    'updated_at' => now()->utc(),
                ]);
            });
            $this->fail('Expected QueryException for approved_exempt entry missing exception evidence.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }

        try {
            DB::transaction(static function () use ($election, $version, $otherMember, $operator): void {
                DB::table('election_voter_roll_entries')->insert([
                    'election_id' => $election->id,
                    'election_voter_roll_version_id' => $version->id,
                    'member_id' => $otherMember->id,
                    'entry_status' => ElectionVoterRollEntryStatus::HeldUnresolved->value,
                    'admission_basis' => ElectionVoterRollAdmissionBasis::DisputedEligibility->value,
                    'grants_roll_eligibility' => true,
                    'source_reference' => 'SYN-ROLL-HOLD-BAD',
                    'authority_reference' => 'SYN-LCOM-2027-01',
                    'contact_channel_status' => ElectionVoterContactChannelStatus::NotAssessed->value,
                    'change_reason' => 'Disputed entry should never grant access.',
                    'recorded_by_user_id' => $operator->id,
                    'updated_by_user_id' => $operator->id,
                    'created_at' => now()->utc(),
                    'updated_at' => now()->utc(),
                ]);
            });
            $this->fail('Expected QueryException for held_unresolved entry attempting grants_roll_eligibility = true.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }

        try {
            DB::transaction(static function () use ($election, $version, $operator): void {
                DB::table('election_voter_roll_entries')->insert([
                    'election_id' => $election->id,
                    'election_voter_roll_version_id' => $version->id,
                    'member_id' => null,
                    'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
                    'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList->value,
                    'grants_roll_eligibility' => true,
                    'source_reference' => 'SYN-ROLL-NO-MEMBER',
                    'authority_reference' => 'SYN-LCOM-2027-01',
                    'contact_channel_status' => ElectionVoterContactChannelStatus::NotAssessed->value,
                    'recorded_by_user_id' => $operator->id,
                    'updated_by_user_id' => $operator->id,
                    'created_at' => now()->utc(),
                    'updated_at' => now()->utc(),
                ]);
            });
            $this->fail('Expected QueryException for admitted entry missing stable member_id.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }
    }

    public function test_database_constraints_enforce_single_draft_single_current_and_cross_election_isolation(): void
    {
        $operator = User::factory()->create();

        $electionA = Election::factory()->create([
            'election_code' => 'SYN-2027-ISO-A',
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $electionB = Election::factory()->create([
            'election_code' => 'SYN-2027-ISO-B',
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $draftA = ElectionVoterRollVersion::factory()->create([
            'election_id' => $electionA->id,
            'version_number' => 1,
            'status' => ElectionVoterRollVersionStatus::Draft,
            'is_current' => false,
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        try {
            DB::transaction(static function () use ($electionA, $operator): void {
                DB::table('election_voter_roll_versions')->insert([
                    'election_id' => $electionA->id,
                    'version_number' => 2,
                    'status' => ElectionVoterRollVersionStatus::Draft->value,
                    'is_current' => false,
                    'list_source' => 'Synthetic Second Draft',
                    'authority_reference' => 'SYN-LCOM-2027-02',
                    'created_by_user_id' => $operator->id,
                    'updated_by_user_id' => $operator->id,
                    'created_at' => now()->utc(),
                    'updated_at' => now()->utc(),
                ]);
            });
            $this->fail('Expected QueryException for second concurrent draft version on same election.');
        } catch (QueryException $exception) {
            $this->assertSame('23505', (string) $exception->getCode());
        }

        try {
            DB::transaction(static function () use ($electionB, $draftA, $operator): void {
                DB::table('election_voter_roll_versions')->insert([
                    'election_id' => $electionB->id,
                    'version_number' => 1,
                    'status' => ElectionVoterRollVersionStatus::Draft->value,
                    'is_current' => false,
                    'parent_version_id' => $draftA->id,
                    'list_source' => 'Cross Election Parent',
                    'authority_reference' => 'SYN-LCOM-CROSS',
                    'created_by_user_id' => $operator->id,
                    'updated_by_user_id' => $operator->id,
                    'created_at' => now()->utc(),
                    'updated_at' => now()->utc(),
                ]);
            });
            $this->fail('Expected QueryException for cross-election parent_version_id.');
        } catch (QueryException $exception) {
            $this->assertSame('23503', (string) $exception->getCode());
        }

        try {
            DB::transaction(static function () use ($electionB, $draftA, $operator): void {
                DB::table('election_voter_roll_entries')->insert([
                    'election_id' => $electionB->id,
                    'election_voter_roll_version_id' => $draftA->id,
                    'member_id' => null,
                    'entry_status' => ElectionVoterRollEntryStatus::HeldUnresolved->value,
                    'admission_basis' => ElectionVoterRollAdmissionBasis::UnmatchedIdentity->value,
                    'grants_roll_eligibility' => false,
                    'source_reference' => 'SYN-CROSS-ENTRY',
                    'authority_reference' => 'SYN-LCOM-CROSS',
                    'unresolved_identity_label' => 'Cross-election attempt',
                    'contact_channel_status' => ElectionVoterContactChannelStatus::NotAssessed->value,
                    'change_reason' => 'Should be blocked by composite FK.',
                    'recorded_by_user_id' => $operator->id,
                    'updated_by_user_id' => $operator->id,
                    'created_at' => now()->utc(),
                    'updated_at' => now()->utc(),
                ]);
            });
            $this->fail('Expected QueryException for entry pointing to roll version in another election.');
        } catch (QueryException $exception) {
            $this->assertSame('23503', (string) $exception->getCode());
        }
    }

    public function test_frozen_roll_versions_entries_and_audit_events_are_immutable_at_db_and_model_layers(): void
    {
        $operator = User::factory()->create();
        $member = Member::factory()->create();
        $otherMember = Member::factory()->create();
        $election = Election::factory()->create([
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $version = ElectionVoterRollVersion::factory()->create([
            'election_id' => $election->id,
            'version_number' => 1,
            'status' => ElectionVoterRollVersionStatus::Draft,
            'is_current' => false,
            'created_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $entry = ElectionVoterRollEntry::factory()->create([
            'election_id' => $election->id,
            'election_voter_roll_version_id' => $version->id,
            'member_id' => $member->id,
            'recorded_by_user_id' => $operator->id,
            'updated_by_user_id' => $operator->id,
        ]);

        $version->update([
            'status' => ElectionVoterRollVersionStatus::Frozen,
            'is_current' => true,
            'frozen_at' => now()->utc(),
            'frozen_by_user_id' => $operator->id,
            'effective_changes_snapshot' => [
                'parent_version_number' => null,
                'admitted_count' => 1,
                'carried_forward_count' => 0,
                'newly_admitted_count' => 1,
                'exempt_count' => 0,
                'removed_count' => 0,
                'held_unresolved_count' => 0,
            ],
        ]);

        try {
            DB::transaction(static function () use ($version): void {
                DB::table('election_voter_roll_versions')
                    ->where('id', $version->id)
                    ->update(['list_source' => 'Tampered Source']);
            });
            $this->fail('Expected QueryException when mutating frozen roll version metadata in DB.');
        } catch (QueryException $exception) {
            $this->assertSame('P0001', (string) $exception->getCode());
        }

        try {
            DB::transaction(static function () use ($election, $version, $otherMember, $operator): void {
                DB::table('election_voter_roll_entries')->insert([
                    'election_id' => $election->id,
                    'election_voter_roll_version_id' => $version->id,
                    'member_id' => $otherMember->id,
                    'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
                    'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList->value,
                    'grants_roll_eligibility' => true,
                    'source_reference' => 'SYN-TAMPER-INSERT',
                    'authority_reference' => 'SYN-TAMPER',
                    'contact_channel_status' => ElectionVoterContactChannelStatus::NotAssessed->value,
                    'recorded_by_user_id' => $operator->id,
                    'updated_by_user_id' => $operator->id,
                    'created_at' => now()->utc(),
                    'updated_at' => now()->utc(),
                ]);
            });
            $this->fail('Expected QueryException when inserting entry into a frozen roll version.');
        } catch (QueryException $exception) {
            $this->assertSame('P0001', (string) $exception->getCode());
        }

        try {
            DB::transaction(static function () use ($entry): void {
                DB::table('election_voter_roll_entries')
                    ->where('id', $entry->id)
                    ->update(['source_reference' => 'TAMPERED']);
            });
            $this->fail('Expected QueryException when updating entry in a frozen roll version.');
        } catch (QueryException $exception) {
            $this->assertSame('P0001', (string) $exception->getCode());
        }

        try {
            DB::transaction(static function () use ($entry): void {
                DB::table('election_voter_roll_entries')
                    ->where('id', $entry->id)
                    ->delete();
            });
            $this->fail('Expected QueryException when deleting entry in a frozen roll version.');
        } catch (QueryException $exception) {
            $this->assertSame('P0001', (string) $exception->getCode());
        }

        $event = ElectionVoterRollEvent::query()->create([
            'election_id' => $election->id,
            'election_voter_roll_version_id' => $version->id,
            'actor_user_id' => $operator->id,
            'event_type' => ElectionVoterRollEventType::RollVersionFrozen,
            'subject_type' => 'roll_version',
            'subject_id' => $version->id,
            'occurred_at' => CarbonImmutable::now('UTC'),
            'authority_reference' => 'SYN-LCOM-2027-01',
            'change_reason' => null,
            'before_snapshot' => null,
            'after_snapshot' => ['version_number' => 1],
        ]);

        try {
            $event->update(['authority_reference' => 'MUTATED']);
            $this->fail('Expected LogicException when mutating immutable voter roll event.');
        } catch (LogicException) {
            $this->assertSame('SYN-LCOM-2027-01', $event->fresh()?->authority_reference);
        }

        try {
            $event->delete();
            $this->fail('Expected LogicException when deleting immutable voter roll event.');
        } catch (LogicException) {
            $this->assertNotNull($event->fresh());
        }

        DB::table('election_voter_roll_versions')
            ->where('id', $version->id)
            ->update([
                'is_current' => false,
                'updated_by_user_id' => $operator->id,
                'updated_at' => now()->utc(),
            ]);

        $this->assertFalse((bool) $version->fresh()?->is_current);
    }
}
