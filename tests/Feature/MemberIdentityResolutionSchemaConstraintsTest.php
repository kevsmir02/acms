<?php

namespace Tests\Feature;

use App\Enums\MemberIdentityClassification;
use App\Enums\MemberIdentityDecisionOutcome;
use App\Enums\MemberIdentityDecisionReviewStatus;
use App\Enums\MemberIdentityResolutionStatus;
use App\Models\LegacyIdentityCandidate;
use App\Models\Member;
use App\Models\MemberIdentityDecision;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class MemberIdentityResolutionSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_enforces_postgresql_invariants_for_identity_decisions_and_candidate_resolution_state(): void
    {
        $actor = User::factory()->create();
        $reviewer = User::factory()->create();
        $member = Member::factory()->create();
        $candidate = LegacyIdentityCandidate::factory()->create([
            'pma_number' => 'SYN-PMA-SCHEMA-01',
            'prc_number' => 'SYN-PRC-SCHEMA-01',
        ]);

        $this->assertDatabaseHas('legacy_identity_candidates', [
            'id' => $candidate->id,
            'identity_classification' => MemberIdentityClassification::Unclassified->value,
            'resolution_status' => MemberIdentityResolutionStatus::HeldForReview->value,
            'resolved_member_id' => null,
            'active_decision_id' => null,
            'pending_review_decision_id' => null,
        ]);

        $now = CarbonImmutable::now('UTC');

        $this->assertConstraintViolation(static function () use ($candidate, $actor, $now): void {
            DB::table('member_identity_decisions')->insert([
                'identity_candidate_id' => $candidate->id,
                'decision_sequence' => 1,
                'supersedes_decision_id' => null,
                'identity_classification' => MemberIdentityClassification::Placeholder->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::KeepSeparateIdentities->value,
                'target_member_id' => null,
                'actor_user_id' => $actor->id,
                'decided_at' => $now,
                'rationale' => 'Mismatched classification and outcome.',
                'evidence_reference' => 'SYN-EV-01',
                'source_references' => json_encode(['record_ref' => $candidate->legacy_source_record_ref], JSON_THROW_ON_ERROR),
                'requires_review' => false,
                'review_status' => MemberIdentityDecisionReviewStatus::Approved->value,
            ]);
        });

        $this->assertConstraintViolation(static function () use ($candidate, $actor, $now): void {
            DB::table('member_identity_decisions')->insert([
                'identity_candidate_id' => $candidate->id,
                'decision_sequence' => 1,
                'supersedes_decision_id' => null,
                'identity_classification' => MemberIdentityClassification::CompetingIdentifier->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::AuthorizeNonconflictingMapping->value,
                'target_member_id' => null,
                'actor_user_id' => $actor->id,
                'decided_at' => $now,
                'rationale' => 'Missing target member.',
                'evidence_reference' => 'SYN-EV-02',
                'source_references' => json_encode(['record_ref' => $candidate->legacy_source_record_ref], JSON_THROW_ON_ERROR),
                'requires_review' => false,
                'review_status' => MemberIdentityDecisionReviewStatus::Approved->value,
            ]);
        });

        $initialDecision = MemberIdentityDecision::query()->create([
            'identity_candidate_id' => $candidate->id,
            'decision_sequence' => 1,
            'supersedes_decision_id' => null,
            'identity_classification' => MemberIdentityClassification::CompetingIdentifier,
            'decision_outcome' => MemberIdentityDecisionOutcome::KeepSeparateIdentities,
            'target_member_id' => null,
            'actor_user_id' => $actor->id,
            'decided_at' => $now,
            'rationale' => 'Verified two distinct physicians sharing legacy PMA number.',
            'evidence_reference' => 'SYN-EV-SEP-01',
            'source_references' => ['record_ref' => $candidate->legacy_source_record_ref],
            'requires_review' => false,
            'review_status' => MemberIdentityDecisionReviewStatus::Approved,
        ]);

        $this->assertConstraintViolation(static function () use ($candidate, $actor, $initialDecision, $now): void {
            DB::table('member_identity_decisions')->insert([
                'identity_candidate_id' => $candidate->id,
                'decision_sequence' => 2,
                'supersedes_decision_id' => $initialDecision->id,
                'identity_classification' => MemberIdentityClassification::Placeholder->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::ConfirmPlaceholder->value,
                'target_member_id' => null,
                'actor_user_id' => $actor->id,
                'decided_at' => $now,
                'rationale' => 'Changed decision attempting to skip review.',
                'evidence_reference' => null,
                'source_references' => json_encode(['record_ref' => $candidate->legacy_source_record_ref], JSON_THROW_ON_ERROR),
                'requires_review' => false,
                'review_status' => MemberIdentityDecisionReviewStatus::Approved->value,
            ]);
        });

        $this->assertConstraintViolation(static function () use ($candidate, $actor, $initialDecision, $now): void {
            DB::table('member_identity_decisions')->insert([
                'identity_candidate_id' => $candidate->id,
                'decision_sequence' => 2,
                'supersedes_decision_id' => $initialDecision->id,
                'identity_classification' => MemberIdentityClassification::Placeholder->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::ConfirmPlaceholder->value,
                'target_member_id' => null,
                'actor_user_id' => $actor->id,
                'decided_at' => $now,
                'rationale' => 'Self-review attempt.',
                'evidence_reference' => null,
                'source_references' => json_encode(['record_ref' => $candidate->legacy_source_record_ref], JSON_THROW_ON_ERROR),
                'requires_review' => true,
                'review_status' => MemberIdentityDecisionReviewStatus::Approved->value,
                'reviewed_by_user_id' => $actor->id,
                'reviewed_at' => $now,
                'review_notes' => 'Attempted self-approval.',
            ]);
        });

        $pendingDecision = MemberIdentityDecision::query()->create([
            'identity_candidate_id' => $candidate->id,
            'decision_sequence' => 2,
            'supersedes_decision_id' => $initialDecision->id,
            'identity_classification' => MemberIdentityClassification::CompetingIdentifier,
            'decision_outcome' => MemberIdentityDecisionOutcome::AuthorizeNonconflictingMapping,
            'target_member_id' => $member->id,
            'corrected_pma_number' => 'SYN-PMA-CORR-01',
            'actor_user_id' => $actor->id,
            'decided_at' => $now,
            'rationale' => 'Superseding decision awaiting independent review.',
            'evidence_reference' => 'SYN-EV-REV-02',
            'source_references' => ['record_ref' => $candidate->legacy_source_record_ref],
            'requires_review' => true,
            'review_status' => MemberIdentityDecisionReviewStatus::PendingReview,
        ]);

        $this->assertConstraintViolation(static function () use ($candidate, $actor, $initialDecision, $now): void {
            DB::table('member_identity_decisions')->insert([
                'identity_candidate_id' => $candidate->id,
                'decision_sequence' => 3,
                'supersedes_decision_id' => $initialDecision->id,
                'identity_classification' => MemberIdentityClassification::Placeholder->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::ConfirmPlaceholder->value,
                'target_member_id' => null,
                'actor_user_id' => $actor->id,
                'decided_at' => $now,
                'rationale' => 'Second simultaneous pending decision.',
                'evidence_reference' => null,
                'source_references' => json_encode(['record_ref' => $candidate->legacy_source_record_ref], JSON_THROW_ON_ERROR),
                'requires_review' => true,
                'review_status' => MemberIdentityDecisionReviewStatus::PendingReview->value,
            ]);
        });

        $this->assertConstraintViolation(static function () use ($candidate, $member): void {
            DB::table('legacy_identity_candidates')
                ->where('id', $candidate->id)
                ->update([
                    'resolution_status' => MemberIdentityResolutionStatus::KeptSeparate->value,
                    'resolved_member_id' => $member->id,
                ]);
        });

        $this->assertConstraintViolation(static function () use ($candidate): void {
            DB::table('legacy_identity_candidates')
                ->where('id', $candidate->id)
                ->update([
                    'resolution_status' => MemberIdentityResolutionStatus::MappingApplied->value,
                    'resolved_member_id' => null,
                ]);
        });

        $pendingDecision->review_status = MemberIdentityDecisionReviewStatus::Approved;
        $pendingDecision->reviewed_by_user_id = $reviewer->id;
        $pendingDecision->reviewed_at = $now;
        $pendingDecision->review_notes = 'Independently reviewed and approved.';
        $pendingDecision->save();

        try {
            $initialDecision->rationale = 'Silent overwrite attempt.';
            $initialDecision->save();
            $this->fail('Expected LogicException when modifying immutable decision rationale.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        try {
            $initialDecision->delete();
            $this->fail('Expected LogicException when deleting immutable decision.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }
    }

    private function assertConstraintViolation(callable $callback): void
    {
        DB::beginTransaction();

        try {
            $callback();
            $this->fail('Expected PostgreSQL QueryException for constraint violation.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        } finally {
            DB::rollBack();
        }
    }
}
