<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legacy_identity_candidates', function (Blueprint $table): void {
            $table->string('identity_classification', 48)
                ->default('unclassified')
                ->after('recorded_classification');
            $table->string('resolution_status', 64)
                ->default('held_for_review')
                ->after('identity_classification');
            $table->foreignId('active_decision_id')
                ->nullable()
                ->after('resolved_member_id')
                ->constrained('member_identity_decisions')
                ->nullOnDelete();
            $table->foreignId('pending_review_decision_id')
                ->nullable()
                ->after('active_decision_id')
                ->constrained('member_identity_decisions')
                ->nullOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_identity_candidates
            ADD CONSTRAINT legacy_identity_candidates_classification_check
            CHECK (identity_classification IN (
                'unclassified',
                'placeholder',
                'dual_role',
                'competing_identifier'
            ))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_identity_candidates
            ADD CONSTRAINT legacy_identity_candidates_resolution_status_check
            CHECK (resolution_status IN (
                'held_for_review',
                'confirmed_placeholder',
                'confirmed_dual_role',
                'kept_separate',
                'mapping_authorized',
                'mapping_applied',
                'merge_held_gate_05',
                'pending_decision_review'
            ))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_identity_candidates
            ADD CONSTRAINT legacy_identity_candidates_mapping_applied_requires_member_check
            CHECK (
                resolution_status <> 'mapping_applied'
                OR resolved_member_id IS NOT NULL
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_identity_candidates
            ADD CONSTRAINT legacy_identity_candidates_pending_review_requires_decision_check
            CHECK (
                resolution_status <> 'pending_decision_review'
                OR pending_review_decision_id IS NOT NULL
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_identity_candidates
            ADD CONSTRAINT legacy_identity_candidates_non_mapping_status_clears_member_check
            CHECK (
                resolution_status NOT IN (
                    'confirmed_placeholder',
                    'confirmed_dual_role',
                    'kept_separate',
                    'merge_held_gate_05'
                )
                OR resolved_member_id IS NULL
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE legacy_identity_candidates DROP CONSTRAINT IF EXISTS legacy_identity_candidates_non_mapping_status_clears_member_check');
        DB::statement('ALTER TABLE legacy_identity_candidates DROP CONSTRAINT IF EXISTS legacy_identity_candidates_pending_review_requires_decision_check');
        DB::statement('ALTER TABLE legacy_identity_candidates DROP CONSTRAINT IF EXISTS legacy_identity_candidates_mapping_applied_requires_member_check');
        DB::statement('ALTER TABLE legacy_identity_candidates DROP CONSTRAINT IF EXISTS legacy_identity_candidates_resolution_status_check');
        DB::statement('ALTER TABLE legacy_identity_candidates DROP CONSTRAINT IF EXISTS legacy_identity_candidates_classification_check');

        Schema::table('legacy_identity_candidates', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('pending_review_decision_id');
            $table->dropConstrainedForeignId('active_decision_id');
            $table->dropColumn([
                'identity_classification',
                'resolution_status',
            ]);
        });
    }
};
