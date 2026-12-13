<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_election_archive_candidates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('election_archive_id')
                ->constrained('legacy_election_archives')
                ->cascadeOnDelete();
            $table->string('legacy_candidate_id', 128);
            $table->string('legacy_position_code', 128)->nullable();
            $table->string('legacy_position_title', 160)->nullable();
            $table->string('candidate_name', 180)->nullable();
            $table->boolean('is_unresolved')->default(false);
            $table->text('unresolved_reason')->nullable();
            $table->string('matched_member_legacy_ref', 128)->nullable();
            $table->jsonb('preserved_metadata');
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_election_archive_candidates
            ADD CONSTRAINT legacy_election_archive_candidates_id_not_blank_check
            CHECK (BTRIM(legacy_candidate_id) <> '' AND jsonb_typeof(preserved_metadata) = 'object')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_election_archive_candidates
            ADD CONSTRAINT legacy_election_archive_candidates_resolution_check
            CHECK (
                (
                    is_unresolved = TRUE
                    AND candidate_name IS NULL
                    AND unresolved_reason IS NOT NULL
                    AND BTRIM(unresolved_reason) <> ''
                )
                OR (
                    is_unresolved = FALSE
                    AND candidate_name IS NOT NULL
                    AND BTRIM(candidate_name) <> ''
                    AND unresolved_reason IS NULL
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX legacy_election_archive_candidates_archive_legacy_id_unique
            ON legacy_election_archive_candidates (election_archive_id, legacy_candidate_id)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_election_archive_candidates');
    }
};
