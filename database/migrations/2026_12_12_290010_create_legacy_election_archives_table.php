<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_election_archives', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')
                ->constrained('legacy_import_batches')
                ->restrictOnDelete();
            $table->foreignId('last_conversion_run_id')
                ->nullable()
                ->constrained('legacy_conversion_runs')
                ->nullOnDelete();
            $table->string('stable_election_key', 128);
            $table->string('source_dataset_id', 128);
            $table->string('source_version', 64);
            $table->string('source_election_ref', 128);
            $table->char('manifest_sha256', 64);
            $table->smallInteger('election_year');
            $table->string('title', 180);
            $table->string('source_platform_label', 120);
            $table->boolean('is_synthetic');
            $table->string('roster_disposition', 32);
            $table->text('roster_absent_reason')->nullable();
            $table->integer('roster_entry_count')->default(0);
            $table->boolean('uses_current_roster_substitution')->default(false);
            $table->boolean('converts_participation_to_eligibility')->default(false);
            $table->boolean('certification_inferred')->default(false);
            $table->boolean('named_ballot_access_restricted')->default(true);
            $table->string('custody_status', 32);
            $table->jsonb('authority_gates');
            $table->integer('recorded_candidate_count')->default(0);
            $table->integer('unresolved_candidate_count')->default(0);
            $table->integer('recorded_ballot_count')->default(0);
            $table->integer('repeated_choice_ballot_count')->default(0);
            $table->integer('repeated_group_count')->default(0);
            $table->integer('total_recorded_selections')->default(0);
            $table->jsonb('recorded_result_summary');
            $table->char('evidence_fingerprint', 64);
            $table->timestampTz('preserved_at');
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_election_archives
            ADD CONSTRAINT legacy_election_archives_identifiers_not_blank_check
            CHECK (
                BTRIM(stable_election_key) <> ''
                AND BTRIM(source_dataset_id) <> ''
                AND BTRIM(source_version) <> ''
                AND BTRIM(source_election_ref) <> ''
                AND BTRIM(title) <> ''
                AND BTRIM(source_platform_label) <> ''
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_election_archives
            ADD CONSTRAINT legacy_election_archives_year_check
            CHECK (election_year BETWEEN 1950 AND 2100)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_election_archives
            ADD CONSTRAINT legacy_election_archives_hashes_hex_check
            CHECK (
                manifest_sha256 ~ '^[0-9a-f]{64}$'
                AND evidence_fingerprint ~ '^[0-9a-f]{64}$'
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_election_archives
            ADD CONSTRAINT legacy_election_archives_roster_disposition_check
            CHECK (
                (roster_disposition = 'preserved' AND roster_absent_reason IS NULL AND roster_entry_count >= 0)
                OR (
                    roster_disposition = 'absent'
                    AND roster_absent_reason IS NOT NULL
                    AND BTRIM(roster_absent_reason) <> ''
                    AND roster_entry_count = 0
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_election_archives
            ADD CONSTRAINT legacy_election_archives_custody_invariants_check
            CHECK (
                uses_current_roster_substitution = FALSE
                AND converts_participation_to_eligibility = FALSE
                AND certification_inferred = FALSE
                AND named_ballot_access_restricted = TRUE
                AND custody_status IN ('restricted_custody', 'sealed_evidence_only')
                AND jsonb_typeof(authority_gates) = 'array'
                AND jsonb_array_length(authority_gates) > 0
                AND jsonb_typeof(recorded_result_summary) = 'object'
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_election_archives
            ADD CONSTRAINT legacy_election_archives_counts_non_negative_check
            CHECK (
                recorded_candidate_count >= 0
                AND unresolved_candidate_count >= 0
                AND recorded_ballot_count >= 0
                AND repeated_choice_ballot_count >= 0
                AND repeated_choice_ballot_count <= recorded_ballot_count
                AND repeated_group_count >= 0
                AND total_recorded_selections >= 0
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX legacy_election_archives_dataset_stable_key_unique
            ON legacy_election_archives (source_dataset_id, stable_election_key)
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX legacy_election_archives_year_idx
            ON legacy_election_archives (election_year DESC, stable_election_key ASC)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_election_archives');
    }
};
