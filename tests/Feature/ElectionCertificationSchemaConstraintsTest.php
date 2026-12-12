<?php

namespace Tests\Feature;

use App\Enums\ElectionCertificationHoldStatus;
use App\Enums\ElectionCertificationHoldType;
use App\Enums\ElectionVoterRollVersionStatus;
use App\Models\CertifiedElectionResult;
use App\Models\Election;
use App\Models\ElectionCertificationHold;
use App\Models\ElectionPosition;
use App\Models\ElectionVoterRollVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ElectionCertificationSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_certified_results_enforce_immutability_trigger_and_only_allow_authorized_supersession_link(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $election = Election::factory()->create([
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);
        $rollVersion = ElectionVoterRollVersion::factory()->create([
            'election_id' => $election->id,
            'version_number' => 1,
            'status' => ElectionVoterRollVersionStatus::Frozen,
            'is_current' => true,
            'effective_changes_snapshot' => ['admitted_count' => 2],
            'frozen_at' => CarbonImmutable::now('UTC'),
            'frozen_by_user_id' => $actor->id,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        $v1 = CertifiedElectionResult::factory()->create([
            'election_id' => $election->id,
            'version_number' => 1,
            'is_current' => true,
            'authoritative_roll_version_id' => $rollVersion->id,
            'certified_by_user_id' => $actor->id,
        ]);

        try {
            DB::transaction(static function () use ($v1): void {
                DB::table('election_certified_results')
                    ->where('id', $v1->id)
                    ->update(['authority_reference' => 'TAMPERED-REF']);
            });
            $this->fail('Expected immutability trigger to reject authority_reference update.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', strtolower($exception->getMessage()));
        }

        try {
            DB::transaction(static function () use ($v1): void {
                DB::table('election_certified_results')
                    ->where('id', $v1->id)
                    ->update(['frozen_totals_snapshot' => json_encode(['positions' => []], JSON_THROW_ON_ERROR)]);
            });
            $this->fail('Expected immutability trigger to reject frozen_totals_snapshot update.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', strtolower($exception->getMessage()));
        }

        try {
            DB::transaction(static function () use ($v1): void {
                DB::table('election_certified_results')
                    ->where('id', $v1->id)
                    ->update(['snapshot_sha256' => str_repeat('a', 64)]);
            });
            $this->fail('Expected immutability trigger to reject snapshot_sha256 update.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', strtolower($exception->getMessage()));
        }

        try {
            DB::transaction(static function () use ($v1): void {
                DB::table('election_certified_results')
                    ->where('id', $v1->id)
                    ->delete();
            });
            $this->fail('Expected immutability trigger to reject certified result deletion.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', strtolower($exception->getMessage()));
        }

        $now = CarbonImmutable::now('UTC');
        $v2Id = null;

        DB::transaction(function () use ($v1, $election, $rollVersion, $actor, $now, &$v2Id): void {
            $row = DB::selectOne("SELECT nextval(pg_get_serial_sequence('election_certified_results', 'id')) AS id");
            $v2Id = (int) $row->id;

            DB::table('election_certified_results')
                ->where('id', $v1->id)
                ->update([
                    'is_current' => false,
                    'superseded_by_result_id' => $v2Id,
                    'superseded_at' => $now,
                ]);

            DB::table('election_certified_results')->insert([
                'id' => $v2Id,
                'election_id' => $election->id,
                'version_number' => 2,
                'is_current' => true,
                'supersedes_result_id' => $v1->id,
                'superseded_by_result_id' => null,
                'superseded_at' => null,
                'authoritative_roll_version_id' => $rollVersion->id,
                'turnout_basis_snapshot' => json_encode(['accepted_ballots_count' => 2], JSON_THROW_ON_ERROR),
                'frozen_totals_snapshot' => json_encode(['positions' => []], JSON_THROW_ON_ERROR),
                'adjudication_snapshot' => json_encode(['resolved_holds' => []], JSON_THROW_ON_ERROR),
                'snapshot_sha256' => str_repeat('b', 64),
                'authority_reference' => 'SYN-COMELEC-CERT-V2',
                'certification_notes' => 'Post-adjudication update.',
                'supersession_authority_reference' => 'SYN-COMELEC-SUPERSEDE-V2',
                'supersession_reason' => 'Adjudicated protest resolution.',
                'certified_by_user_id' => $actor->id,
                'certified_at' => $now,
                'certification_date_local' => $now->setTimezone('Asia/Manila')->toDateString(),
                'idempotency_key' => 'syn-schema-v2',
                'created_at' => $now,
            ]);
        });

        $v1->refresh();
        $this->assertFalse($v1->is_current);
        $this->assertSame($v2Id, $v1->superseded_by_result_id);
        $this->assertNotNull($v1->superseded_at);

        try {
            DB::transaction(static function () use ($v1): void {
                DB::table('election_certified_results')
                    ->where('id', $v1->id)
                    ->update([
                        'is_current' => true,
                        'superseded_by_result_id' => null,
                        'superseded_at' => null,
                    ]);
            });
            $this->fail('Expected immutability trigger to reject reverting a superseded certified result.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', strtolower($exception->getMessage()));
        }
    }

    public function test_certified_results_enforce_unique_current_hash_format_and_supersession_checks(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $election = Election::factory()->create([
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);
        $otherElection = Election::factory()->create([
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);
        $rollVersion = ElectionVoterRollVersion::factory()->create([
            'election_id' => $election->id,
            'version_number' => 1,
            'status' => ElectionVoterRollVersionStatus::Frozen,
            'is_current' => true,
            'effective_changes_snapshot' => ['admitted_count' => 1],
            'frozen_at' => CarbonImmutable::now('UTC'),
            'frozen_by_user_id' => $actor->id,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);
        $otherRollVersion = ElectionVoterRollVersion::factory()->create([
            'election_id' => $otherElection->id,
            'version_number' => 1,
            'status' => ElectionVoterRollVersionStatus::Frozen,
            'is_current' => true,
            'effective_changes_snapshot' => ['admitted_count' => 1],
            'frozen_at' => CarbonImmutable::now('UTC'),
            'frozen_by_user_id' => $actor->id,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        try {
            DB::transaction(static function () use ($election, $otherRollVersion, $actor): void {
                CertifiedElectionResult::factory()->create([
                    'election_id' => $election->id,
                    'authoritative_roll_version_id' => $otherRollVersion->id,
                    'certified_by_user_id' => $actor->id,
                ]);
            });
            $this->fail('Expected same-election FK violation for authoritative_roll_version_id.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('election_certified_results_roll_same_election_fk', $exception->getMessage());
        }

        try {
            DB::transaction(static function () use ($election, $rollVersion, $actor): void {
                CertifiedElectionResult::factory()->create([
                    'election_id' => $election->id,
                    'authoritative_roll_version_id' => $rollVersion->id,
                    'snapshot_sha256' => 'not-a-valid-sha256',
                    'certified_by_user_id' => $actor->id,
                ]);
            });
            $this->fail('Expected CHECK violation for invalid snapshot_sha256 format.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('election_certified_results_sha256_check', $exception->getMessage());
        }

        CertifiedElectionResult::factory()->create([
            'election_id' => $election->id,
            'version_number' => 1,
            'is_current' => true,
            'authoritative_roll_version_id' => $rollVersion->id,
            'certified_by_user_id' => $actor->id,
        ]);

        try {
            DB::transaction(static function () use ($election, $rollVersion, $actor): void {
                CertifiedElectionResult::factory()->create([
                    'election_id' => $election->id,
                    'version_number' => 2,
                    'is_current' => true,
                    'supersedes_result_id' => null,
                    'authoritative_roll_version_id' => $rollVersion->id,
                    'certified_by_user_id' => $actor->id,
                ]);
            });
            $this->fail('Expected constraint violation for second current certified result.');
        } catch (QueryException $exception) {
            $this->assertNotEmpty($exception->getMessage());
        }
    }

    public function test_certification_holds_enforce_same_election_position_resolution_metadata_and_immutability_once_resolved(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $election = Election::factory()->create([
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);
        $otherElection = Election::factory()->create([
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);
        $otherPosition = ElectionPosition::factory()->create([
            'election_id' => $otherElection->id,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        try {
            DB::transaction(static function () use ($election, $otherPosition, $actor): void {
                ElectionCertificationHold::factory()->create([
                    'election_id' => $election->id,
                    'election_position_id' => $otherPosition->id,
                    'opened_by_user_id' => $actor->id,
                ]);
            });
            $this->fail('Expected same-election FK violation for hold position.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('election_certification_holds_position_same_election_fk', $exception->getMessage());
        }

        $hold = ElectionCertificationHold::factory()->create([
            'election_id' => $election->id,
            'hold_type' => ElectionCertificationHoldType::Protest,
            'status' => ElectionCertificationHoldStatus::Open,
            'opened_by_user_id' => $actor->id,
        ]);

        try {
            DB::transaction(static function () use ($hold): void {
                DB::table('election_certification_holds')
                    ->where('id', $hold->id)
                    ->update(['status' => ElectionCertificationHoldStatus::Resolved->value]);
            });
            $this->fail('Expected CHECK violation when resolving hold without adjudication metadata.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('election_certification_holds_resolution_metadata_check', $exception->getMessage());
        }

        $now = CarbonImmutable::now('UTC');
        DB::table('election_certification_holds')
            ->where('id', $hold->id)
            ->update([
                'status' => ElectionCertificationHoldStatus::Resolved->value,
                'resolved_by_user_id' => $actor->id,
                'resolved_at' => $now,
                'adjudication_authority_reference' => 'SYN-COMELEC-ADJ-01',
                'adjudication_disposition' => 'Protest dismissed after recount verification.',
                'updated_at' => $now,
            ]);

        try {
            DB::transaction(static function () use ($hold): void {
                DB::table('election_certification_holds')
                    ->where('id', $hold->id)
                    ->update(['adjudication_disposition' => 'Tampered disposition']);
            });
            $this->fail('Expected trigger to block mutation of resolved certification hold.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', strtolower($exception->getMessage()));
        }

        try {
            DB::transaction(static function () use ($hold): void {
                DB::table('election_certification_holds')
                    ->where('id', $hold->id)
                    ->delete();
            });
            $this->fail('Expected trigger to block deletion of certification hold.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', strtolower($exception->getMessage()));
        }
    }
}
