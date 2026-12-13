<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('election_certified_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('election_id')
                ->constrained('elections')
                ->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->boolean('is_current')->default(true);
            $table->unsignedBigInteger('supersedes_result_id')->nullable();
            $table->unsignedBigInteger('superseded_by_result_id')->nullable();
            $table->timestampTz('superseded_at')->nullable();
            $table->unsignedBigInteger('authoritative_roll_version_id');
            $table->jsonb('turnout_basis_snapshot');
            $table->jsonb('frozen_totals_snapshot');
            $table->jsonb('adjudication_snapshot');
            $table->char('snapshot_sha256', 64);
            $table->string('authority_reference', 255);
            $table->string('certification_notes', 2000)->nullable();
            $table->string('supersession_authority_reference', 255)->nullable();
            $table->string('supersession_reason', 2000)->nullable();
            $table->foreignId('certified_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('certified_at');
            $table->date('certification_date_local');
            $table->string('idempotency_key', 128)->nullable();
            $table->timestampTz('created_at');

            $table->unique(['election_id', 'version_number'], 'election_certified_results_election_version_unique');
            $table->unique(['election_id', 'id'], 'election_certified_results_election_id_id_unique');
            $table->index(['election_id', 'certified_at'], 'election_certified_results_election_certified_at_idx');
            $table->index('authoritative_roll_version_id', 'election_certified_results_roll_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE election_certified_results
            ADD CONSTRAINT election_certified_results_roll_same_election_fk
            FOREIGN KEY (election_id, authoritative_roll_version_id)
            REFERENCES election_voter_roll_versions (election_id, id)
            ON DELETE RESTRICT
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_certified_results
            ADD CONSTRAINT election_certified_results_supersedes_same_election_fk
            FOREIGN KEY (election_id, supersedes_result_id)
            REFERENCES election_certified_results (election_id, id)
            ON DELETE RESTRICT
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_certified_results
            ADD CONSTRAINT election_certified_results_superseded_by_same_election_fk
            FOREIGN KEY (election_id, superseded_by_result_id)
            REFERENCES election_certified_results (election_id, id)
            ON DELETE RESTRICT
            DEFERRABLE INITIALLY DEFERRED
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX election_certified_results_one_current_per_election_unique
            ON election_certified_results (election_id)
            WHERE is_current = true
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX election_certified_results_supersedes_unique
            ON election_certified_results (election_id, supersedes_result_id)
            WHERE supersedes_result_id IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX election_certified_results_idempotency_key_unique
            ON election_certified_results (election_id, idempotency_key)
            WHERE idempotency_key IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_certified_results
            ADD CONSTRAINT election_certified_results_version_number_check
            CHECK (version_number >= 1)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_certified_results
            ADD CONSTRAINT election_certified_results_sha256_check
            CHECK (snapshot_sha256 ~ '^[0-9a-f]{64}$')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_certified_results
            ADD CONSTRAINT election_certified_results_authority_ref_non_blank_check
            CHECK (BTRIM(authority_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_certified_results
            ADD CONSTRAINT election_certified_results_notes_non_blank_check
            CHECK (certification_notes IS NULL OR BTRIM(certification_notes) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_certified_results
            ADD CONSTRAINT election_certified_results_idempotency_key_non_blank_check
            CHECK (idempotency_key IS NULL OR BTRIM(idempotency_key) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_certified_results
            ADD CONSTRAINT election_certified_results_snapshots_object_check
            CHECK (
                jsonb_typeof(turnout_basis_snapshot) = 'object'
                AND jsonb_typeof(frozen_totals_snapshot) = 'object'
                AND jsonb_typeof(adjudication_snapshot) = 'object'
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_certified_results
            ADD CONSTRAINT election_certified_results_not_self_links_check
            CHECK (
                (supersedes_result_id IS NULL OR supersedes_result_id <> id)
                AND (superseded_by_result_id IS NULL OR superseded_by_result_id <> id)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_certified_results
            ADD CONSTRAINT election_certified_results_supersession_origin_check
            CHECK (
                (
                    version_number = 1
                    AND supersedes_result_id IS NULL
                    AND supersession_authority_reference IS NULL
                    AND supersession_reason IS NULL
                )
                OR (
                    version_number > 1
                    AND supersedes_result_id IS NOT NULL
                    AND supersession_authority_reference IS NOT NULL
                    AND BTRIM(supersession_authority_reference) <> ''
                    AND supersession_reason IS NOT NULL
                    AND BTRIM(supersession_reason) <> ''
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_certified_results
            ADD CONSTRAINT election_certified_results_current_state_check
            CHECK (
                (
                    is_current = true
                    AND superseded_by_result_id IS NULL
                    AND superseded_at IS NULL
                )
                OR (
                    is_current = false
                    AND superseded_by_result_id IS NOT NULL
                    AND superseded_at IS NOT NULL
                )
            )
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_certified_election_result_mutation()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Certified election results are immutable and cannot be deleted.';
                END IF;

                IF OLD.is_current = false THEN
                    RAISE EXCEPTION 'Superseded certified election results are immutable and cannot be altered.';
                END IF;

                IF NOT (
                    OLD.is_current = true
                    AND NEW.is_current = false
                    AND OLD.superseded_by_result_id IS NULL
                    AND NEW.superseded_by_result_id IS NOT NULL
                    AND OLD.superseded_at IS NULL
                    AND NEW.superseded_at IS NOT NULL
                    AND NEW.id IS NOT DISTINCT FROM OLD.id
                    AND NEW.election_id IS NOT DISTINCT FROM OLD.election_id
                    AND NEW.version_number IS NOT DISTINCT FROM OLD.version_number
                    AND NEW.supersedes_result_id IS NOT DISTINCT FROM OLD.supersedes_result_id
                    AND NEW.authoritative_roll_version_id IS NOT DISTINCT FROM OLD.authoritative_roll_version_id
                    AND NEW.turnout_basis_snapshot IS NOT DISTINCT FROM OLD.turnout_basis_snapshot
                    AND NEW.frozen_totals_snapshot IS NOT DISTINCT FROM OLD.frozen_totals_snapshot
                    AND NEW.adjudication_snapshot IS NOT DISTINCT FROM OLD.adjudication_snapshot
                    AND NEW.snapshot_sha256 IS NOT DISTINCT FROM OLD.snapshot_sha256
                    AND NEW.authority_reference IS NOT DISTINCT FROM OLD.authority_reference
                    AND NEW.certification_notes IS NOT DISTINCT FROM OLD.certification_notes
                    AND NEW.supersession_authority_reference IS NOT DISTINCT FROM OLD.supersession_authority_reference
                    AND NEW.supersession_reason IS NOT DISTINCT FROM OLD.supersession_reason
                    AND NEW.certified_by_user_id IS NOT DISTINCT FROM OLD.certified_by_user_id
                    AND NEW.certified_at IS NOT DISTINCT FROM OLD.certified_at
                    AND NEW.certification_date_local IS NOT DISTINCT FROM OLD.certification_date_local
                    AND NEW.idempotency_key IS NOT DISTINCT FROM OLD.idempotency_key
                    AND NEW.created_at IS NOT DISTINCT FROM OLD.created_at
                ) THEN
                    RAISE EXCEPTION 'Certified election results are immutable and cannot be altered.';
                END IF;

                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER election_certified_results_immutability_trigger
            BEFORE UPDATE OR DELETE ON election_certified_results
            FOR EACH ROW
            EXECUTE FUNCTION prevent_certified_election_result_mutation();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS election_certified_results_immutability_trigger ON election_certified_results;
            DROP FUNCTION IF EXISTS prevent_certified_election_result_mutation();
        SQL);

        Schema::dropIfExists('election_certified_results');
    }
};
