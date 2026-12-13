<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_election_archive_ballot_evidences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('election_archive_id')
                ->constrained('legacy_election_archives')
                ->cascadeOnDelete();
            $table->string('legacy_ballot_id', 128);
            $table->string('custody_scope', 32)->default('restricted_ballot_vault');
            $table->boolean('named_voter_redacted')->default(true);
            $table->boolean('has_repeated_choices')->default(false);
            $table->boolean('has_unresolved_candidates')->default(false);
            $table->integer('selection_count');
            $table->integer('distinct_candidate_count');
            $table->jsonb('repeated_candidate_ids');
            $table->jsonb('unresolved_candidate_ids');
            $table->string('source_cast_at_raw', 64)->nullable();
            $table->string('sealed_evidence_disk', 64);
            $table->string('sealed_evidence_storage_key', 255);
            $table->char('sealed_evidence_sha256', 64);
            $table->bigInteger('sealed_evidence_size_bytes');
            $table->char('evidence_fingerprint', 64);
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_election_archive_ballot_evidences
            ADD CONSTRAINT legacy_election_archive_ballot_evidences_custody_check
            CHECK (
                BTRIM(legacy_ballot_id) <> ''
                AND custody_scope = 'restricted_ballot_vault'
                AND named_voter_redacted = TRUE
                AND selection_count >= 0
                AND distinct_candidate_count >= 0
                AND distinct_candidate_count <= selection_count
                AND jsonb_typeof(repeated_candidate_ids) = 'array'
                AND jsonb_typeof(unresolved_candidate_ids) = 'array'
                AND BTRIM(sealed_evidence_disk) <> ''
                AND BTRIM(sealed_evidence_storage_key) <> ''
                AND sealed_evidence_sha256 ~ '^[0-9a-f]{64}$'
                AND sealed_evidence_size_bytes > 0
                AND evidence_fingerprint ~ '^[0-9a-f]{64}$'
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX legacy_election_archive_ballot_evidences_archive_ballot_unique
            ON legacy_election_archive_ballot_evidences (election_archive_id, legacy_ballot_id)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_election_archive_ballot_evidences');
    }
};
