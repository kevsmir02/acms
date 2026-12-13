<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_identity_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('identity_candidate_id')
                ->constrained('legacy_identity_candidates')
                ->cascadeOnDelete();
            $table->unsignedInteger('decision_sequence');
            $table->foreignId('supersedes_decision_id')
                ->nullable()
                ->constrained('member_identity_decisions')
                ->restrictOnDelete();
            $table->string('identity_classification', 48);
            $table->string('decision_outcome', 64);
            $table->foreignId('target_member_id')
                ->nullable()
                ->constrained('members')
                ->restrictOnDelete();
            $table->string('corrected_pma_number', 64)->nullable();
            $table->string('corrected_prc_number', 64)->nullable();
            $table->foreignId('actor_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('decided_at');
            $table->text('rationale');
            $table->string('evidence_reference', 128)->nullable();
            $table->jsonb('source_references');
            $table->boolean('requires_review')->default(false);
            $table->string('review_status', 32);
            $table->foreignId('reviewed_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->string('review_authority_reference', 128)->nullable();
            $table->timestampTz('applied_at')->nullable();
            $table->foreignId('applied_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->boolean('is_active_application')->default(false);
            $table->jsonb('application_snapshot')->nullable();

            $table->unique(
                ['identity_candidate_id', 'decision_sequence'],
                'member_identity_decisions_candidate_sequence_unique',
            );
            $table->index(['identity_candidate_id', 'decided_at'], 'member_identity_decisions_candidate_time_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE member_identity_decisions
            ADD CONSTRAINT member_identity_decisions_sequence_check
            CHECK (
                (decision_sequence = 1 AND supersedes_decision_id IS NULL)
                OR (decision_sequence > 1 AND supersedes_decision_id IS NOT NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE member_identity_decisions
            ADD CONSTRAINT member_identity_decisions_classification_check
            CHECK (identity_classification IN (
                'placeholder',
                'dual_role',
                'competing_identifier'
            ))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE member_identity_decisions
            ADD CONSTRAINT member_identity_decisions_outcome_check
            CHECK (decision_outcome IN (
                'hold_for_review',
                'confirm_placeholder',
                'confirm_dual_role',
                'keep_separate_identities',
                'authorize_nonconflicting_mapping',
                'hold_existing_account_merge_gate_05'
            ))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE member_identity_decisions
            ADD CONSTRAINT member_identity_decisions_outcome_classification_check
            CHECK (
                (decision_outcome = 'hold_for_review')
                OR (decision_outcome = 'confirm_placeholder' AND identity_classification = 'placeholder')
                OR (decision_outcome = 'confirm_dual_role' AND identity_classification = 'dual_role')
                OR (
                    decision_outcome IN (
                        'keep_separate_identities',
                        'authorize_nonconflicting_mapping',
                        'hold_existing_account_merge_gate_05'
                    )
                    AND identity_classification = 'competing_identifier'
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE member_identity_decisions
            ADD CONSTRAINT member_identity_decisions_target_member_check
            CHECK (
                (
                    decision_outcome IN ('confirm_dual_role', 'authorize_nonconflicting_mapping')
                    AND target_member_id IS NOT NULL
                )
                OR (
                    decision_outcome NOT IN ('confirm_dual_role', 'authorize_nonconflicting_mapping')
                    AND target_member_id IS NULL
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE member_identity_decisions
            ADD CONSTRAINT member_identity_decisions_corrected_identifiers_check
            CHECK (
                decision_outcome = 'authorize_nonconflicting_mapping'
                OR (corrected_pma_number IS NULL AND corrected_prc_number IS NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE member_identity_decisions
            ADD CONSTRAINT member_identity_decisions_rationale_non_empty_check
            CHECK (BTRIM(rationale) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE member_identity_decisions
            ADD CONSTRAINT member_identity_decisions_evidence_reference_check
            CHECK (
                decision_outcome NOT IN (
                    'confirm_dual_role',
                    'keep_separate_identities',
                    'authorize_nonconflicting_mapping',
                    'hold_existing_account_merge_gate_05'
                )
                OR (evidence_reference IS NOT NULL AND BTRIM(evidence_reference) <> '')
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE member_identity_decisions
            ADD CONSTRAINT member_identity_decisions_source_references_object_check
            CHECK (jsonb_typeof(source_references) = 'object')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE member_identity_decisions
            ADD CONSTRAINT member_identity_decisions_changed_requires_review_check
            CHECK (supersedes_decision_id IS NULL OR requires_review = TRUE)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE member_identity_decisions
            ADD CONSTRAINT member_identity_decisions_review_state_check
            CHECK (
                (
                    requires_review = FALSE
                    AND review_status = 'approved'
                    AND reviewed_by_user_id IS NULL
                    AND reviewed_at IS NULL
                    AND review_notes IS NULL
                    AND review_authority_reference IS NULL
                )
                OR (
                    requires_review = TRUE
                    AND review_status = 'pending_review'
                    AND reviewed_by_user_id IS NULL
                    AND reviewed_at IS NULL
                    AND review_notes IS NULL
                    AND review_authority_reference IS NULL
                )
                OR (
                    requires_review = TRUE
                    AND review_status IN ('approved', 'rejected')
                    AND reviewed_by_user_id IS NOT NULL
                    AND reviewed_at IS NOT NULL
                    AND review_notes IS NOT NULL
                    AND BTRIM(review_notes) <> ''
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE member_identity_decisions
            ADD CONSTRAINT member_identity_decisions_independent_reviewer_check
            CHECK (reviewed_by_user_id IS NULL OR reviewed_by_user_id <> actor_user_id)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE member_identity_decisions
            ADD CONSTRAINT member_identity_decisions_application_state_check
            CHECK (
                (
                    applied_at IS NULL
                    AND applied_by_user_id IS NULL
                    AND application_snapshot IS NULL
                    AND is_active_application = FALSE
                )
                OR (
                    applied_at IS NOT NULL
                    AND applied_by_user_id IS NOT NULL
                    AND application_snapshot IS NOT NULL
                    AND jsonb_typeof(application_snapshot) = 'object'
                    AND decision_outcome = 'authorize_nonconflicting_mapping'
                    AND review_status = 'approved'
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX member_identity_decisions_one_pending_review_unique
            ON member_identity_decisions (identity_candidate_id)
            WHERE review_status = 'pending_review'
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX member_identity_decisions_one_active_application_unique
            ON member_identity_decisions (identity_candidate_id)
            WHERE is_active_application = TRUE
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('member_identity_decisions');
    }
};
