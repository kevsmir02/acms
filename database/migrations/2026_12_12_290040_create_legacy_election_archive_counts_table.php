<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_election_archive_counts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('election_archive_id')
                ->constrained('legacy_election_archives')
                ->cascadeOnDelete();
            $table->string('count_scope', 32);
            $table->string('legacy_group_key', 160);
            $table->string('legacy_candidate_id', 128)->nullable();
            $table->foreignId('archive_candidate_id')
                ->nullable()
                ->constrained('legacy_election_archive_candidates')
                ->nullOnDelete();
            $table->boolean('is_unresolved_candidate')->default(false);
            $table->string('legacy_position_code', 128)->nullable();
            $table->string('group_label', 180);
            $table->integer('recorded_count');
            $table->integer('ballot_occurrences_count')->default(0);
            $table->jsonb('repeated_member_ids')->nullable();
            $table->string('recorded_source_status', 120)->nullable();
            $table->boolean('is_inferred_winner')->default(false);
            $table->jsonb('preserved_metadata');
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_election_archive_counts
            ADD CONSTRAINT legacy_election_archive_counts_invariants_check
            CHECK (
                count_scope IN ('candidate_tally', 'repeated_group', 'recorded_result')
                AND BTRIM(legacy_group_key) <> ''
                AND BTRIM(group_label) <> ''
                AND recorded_count >= 0
                AND ballot_occurrences_count >= 0
                AND is_inferred_winner = FALSE
                AND jsonb_typeof(preserved_metadata) = 'object'
                AND (repeated_member_ids IS NULL OR jsonb_typeof(repeated_member_ids) = 'array')
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX legacy_election_archive_counts_scope_key_unique
            ON legacy_election_archive_counts (election_archive_id, count_scope, legacy_group_key)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_election_archive_counts');
    }
};
