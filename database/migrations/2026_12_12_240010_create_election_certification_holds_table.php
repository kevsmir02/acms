<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('election_certification_holds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('election_id')
                ->constrained('elections')
                ->restrictOnDelete();
            $table->unsignedBigInteger('election_position_id')->nullable();
            $table->string('hold_type', 32);
            $table->string('status', 32)->default('open');
            $table->string('title', 255);
            $table->string('summary', 2000);
            $table->string('authority_reference', 255);
            $table->foreignId('opened_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('opened_at');
            $table->foreignId('resolved_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->string('adjudication_authority_reference', 255)->nullable();
            $table->string('adjudication_disposition', 2000)->nullable();
            $table->timestampsTz();

            $table->index(['election_id', 'status'], 'election_certification_holds_election_status_idx');
            $table->index(['election_id', 'hold_type', 'election_position_id'], 'election_certification_holds_type_pos_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE election_certification_holds
            ADD CONSTRAINT election_certification_holds_position_same_election_fk
            FOREIGN KEY (election_id, election_position_id)
            REFERENCES election_positions (election_id, id)
            ON DELETE RESTRICT
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_certification_holds
            ADD CONSTRAINT election_certification_holds_type_check
            CHECK (hold_type IN ('unresolved_tie', 'protest', 'recount_pending'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_certification_holds
            ADD CONSTRAINT election_certification_holds_status_check
            CHECK (status IN ('open', 'resolved'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_certification_holds
            ADD CONSTRAINT election_certification_holds_title_non_blank_check
            CHECK (BTRIM(title) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_certification_holds
            ADD CONSTRAINT election_certification_holds_summary_non_blank_check
            CHECK (BTRIM(summary) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_certification_holds
            ADD CONSTRAINT election_certification_holds_authority_ref_non_blank_check
            CHECK (BTRIM(authority_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_certification_holds
            ADD CONSTRAINT election_certification_holds_resolution_metadata_check
            CHECK (
                (
                    status = 'open'
                    AND resolved_by_user_id IS NULL
                    AND resolved_at IS NULL
                    AND adjudication_authority_reference IS NULL
                    AND adjudication_disposition IS NULL
                )
                OR (
                    status = 'resolved'
                    AND resolved_by_user_id IS NOT NULL
                    AND resolved_at IS NOT NULL
                    AND adjudication_authority_reference IS NOT NULL
                    AND BTRIM(adjudication_authority_reference) <> ''
                    AND adjudication_disposition IS NOT NULL
                    AND BTRIM(adjudication_disposition) <> ''
                )
            )
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_election_certification_hold_mutation()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Election certification holds are immutable audit records and cannot be deleted.';
                END IF;

                IF OLD.status = 'resolved' THEN
                    RAISE EXCEPTION 'Resolved election certification holds are immutable and cannot be altered.';
                END IF;

                IF NEW.election_id IS DISTINCT FROM OLD.election_id
                    OR NEW.election_position_id IS DISTINCT FROM OLD.election_position_id
                    OR NEW.hold_type IS DISTINCT FROM OLD.hold_type
                    OR NEW.title IS DISTINCT FROM OLD.title
                    OR NEW.summary IS DISTINCT FROM OLD.summary
                    OR NEW.authority_reference IS DISTINCT FROM OLD.authority_reference
                    OR NEW.opened_by_user_id IS DISTINCT FROM OLD.opened_by_user_id
                    OR NEW.opened_at IS DISTINCT FROM OLD.opened_at
                    OR NEW.created_at IS DISTINCT FROM OLD.created_at
                THEN
                    RAISE EXCEPTION 'Election certification hold opening metadata is immutable and cannot be altered.';
                END IF;

                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER election_certification_holds_immutability_trigger
            BEFORE UPDATE OR DELETE ON election_certification_holds
            FOR EACH ROW
            EXECUTE FUNCTION prevent_election_certification_hold_mutation();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS election_certification_holds_immutability_trigger ON election_certification_holds;
            DROP FUNCTION IF EXISTS prevent_election_certification_hold_mutation();
        SQL);

        Schema::dropIfExists('election_certification_holds');
    }
};
