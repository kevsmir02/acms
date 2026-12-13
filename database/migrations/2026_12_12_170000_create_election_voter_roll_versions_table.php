<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('election_voter_roll_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('election_id')
                ->constrained('elections')
                ->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('status', 32)->default('draft');
            $table->boolean('is_current')->default(false);
            $table->unsignedBigInteger('parent_version_id')->nullable();
            $table->string('list_source', 255);
            $table->string('authority_reference', 255);
            $table->string('change_summary', 2000)->nullable();
            $table->jsonb('effective_changes_snapshot')->nullable();
            $table->timestampTz('frozen_at')->nullable();
            $table->foreignId('frozen_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('created_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('updated_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['election_id', 'version_number'], 'election_voter_roll_versions_election_version_unique');
            $table->unique(['election_id', 'id'], 'election_voter_roll_versions_election_id_id_unique');
            $table->index(['election_id', 'status'], 'election_voter_roll_versions_election_status_idx');
            $table->index('parent_version_id', 'election_voter_roll_versions_parent_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_versions
            ADD CONSTRAINT election_voter_roll_versions_parent_same_election_fk
            FOREIGN KEY (election_id, parent_version_id)
            REFERENCES election_voter_roll_versions (election_id, id)
            ON DELETE RESTRICT
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX election_voter_roll_versions_one_draft_per_election_unique
            ON election_voter_roll_versions (election_id)
            WHERE status = 'draft'
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX election_voter_roll_versions_one_current_per_election_unique
            ON election_voter_roll_versions (election_id)
            WHERE is_current = true
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_versions
            ADD CONSTRAINT election_voter_roll_versions_version_number_check
            CHECK (version_number >= 1)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_versions
            ADD CONSTRAINT election_voter_roll_versions_status_check
            CHECK (status IN ('draft', 'frozen'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_versions
            ADD CONSTRAINT election_voter_roll_versions_parent_not_self_check
            CHECK (parent_version_id IS NULL OR parent_version_id <> id)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_versions
            ADD CONSTRAINT election_voter_roll_versions_list_source_non_blank_check
            CHECK (BTRIM(list_source) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_versions
            ADD CONSTRAINT election_voter_roll_versions_authority_ref_non_blank_check
            CHECK (BTRIM(authority_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_versions
            ADD CONSTRAINT election_voter_roll_versions_change_summary_non_blank_check
            CHECK (change_summary IS NULL OR BTRIM(change_summary) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_versions
            ADD CONSTRAINT election_voter_roll_versions_freeze_metadata_check
            CHECK (
                (
                    status = 'draft'
                    AND is_current = false
                    AND frozen_at IS NULL
                    AND frozen_by_user_id IS NULL
                    AND effective_changes_snapshot IS NULL
                )
                OR (
                    status = 'frozen'
                    AND frozen_at IS NOT NULL
                    AND frozen_by_user_id IS NOT NULL
                    AND effective_changes_snapshot IS NOT NULL
                    AND jsonb_typeof(effective_changes_snapshot) = 'object'
                )
            )
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_frozen_election_voter_roll_version_mutation()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF OLD.status = 'frozen' THEN
                        RAISE EXCEPTION 'Frozen election voter roll versions are immutable and cannot be deleted.';
                    END IF;
                    RETURN OLD;
                END IF;

                IF OLD.status = 'frozen' THEN
                    IF NEW.election_id IS DISTINCT FROM OLD.election_id
                        OR NEW.version_number IS DISTINCT FROM OLD.version_number
                        OR NEW.status IS DISTINCT FROM OLD.status
                        OR NEW.parent_version_id IS DISTINCT FROM OLD.parent_version_id
                        OR NEW.list_source IS DISTINCT FROM OLD.list_source
                        OR NEW.authority_reference IS DISTINCT FROM OLD.authority_reference
                        OR NEW.change_summary IS DISTINCT FROM OLD.change_summary
                        OR NEW.effective_changes_snapshot IS DISTINCT FROM OLD.effective_changes_snapshot
                        OR NEW.frozen_at IS DISTINCT FROM OLD.frozen_at
                        OR NEW.frozen_by_user_id IS DISTINCT FROM OLD.frozen_by_user_id
                        OR NEW.created_by_user_id IS DISTINCT FROM OLD.created_by_user_id
                        OR NEW.created_at IS DISTINCT FROM OLD.created_at
                        OR (OLD.is_current = false AND NEW.is_current = true)
                    THEN
                        RAISE EXCEPTION 'Frozen election voter roll versions are immutable and cannot be altered.';
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER election_voter_roll_versions_immutability_trigger
            BEFORE UPDATE OR DELETE ON election_voter_roll_versions
            FOR EACH ROW
            EXECUTE FUNCTION prevent_frozen_election_voter_roll_version_mutation();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS election_voter_roll_versions_immutability_trigger ON election_voter_roll_versions;
            DROP FUNCTION IF EXISTS prevent_frozen_election_voter_roll_version_mutation();
        SQL);

        Schema::dropIfExists('election_voter_roll_versions');
    }
};
