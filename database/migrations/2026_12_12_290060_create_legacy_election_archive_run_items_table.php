<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_election_archive_run_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversion_run_id')
                ->constrained('legacy_conversion_runs')
                ->cascadeOnDelete();
            $table->foreignId('election_archive_id')
                ->nullable()
                ->constrained('legacy_election_archives')
                ->nullOnDelete();
            $table->string('stable_election_key', 128);
            $table->string('run_action', 32);
            $table->string('roster_disposition', 32);
            $table->integer('candidate_count')->default(0);
            $table->integer('unresolved_candidate_count')->default(0);
            $table->integer('ballot_evidence_count')->default(0);
            $table->integer('repeated_group_count')->default(0);
            $table->text('summary_message');
            $table->timestampTz('processed_at');
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_election_archive_run_items
            ADD CONSTRAINT legacy_election_archive_run_items_check
            CHECK (
                BTRIM(stable_election_key) <> ''
                AND run_action IN ('preserved', 'reused', 'rejected')
                AND roster_disposition IN ('preserved', 'absent')
                AND candidate_count >= 0
                AND unresolved_candidate_count >= 0
                AND ballot_evidence_count >= 0
                AND repeated_group_count >= 0
                AND BTRIM(summary_message) <> ''
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX legacy_election_archive_run_items_run_key_unique
            ON legacy_election_archive_run_items (conversion_run_id, stable_election_key)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_election_archive_run_items');
    }
};
