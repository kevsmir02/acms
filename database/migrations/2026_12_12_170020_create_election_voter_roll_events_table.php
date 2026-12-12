<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('election_voter_roll_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('election_id')
                ->constrained('elections')
                ->restrictOnDelete();
            $table->unsignedBigInteger('election_voter_roll_version_id');
            $table->foreignId('actor_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('event_type', 64);
            $table->string('subject_type', 32);
            $table->unsignedBigInteger('subject_id');
            $table->timestampTz('occurred_at');
            $table->string('authority_reference', 255);
            $table->string('change_reason', 1000)->nullable();
            $table->jsonb('before_snapshot')->nullable();
            $table->jsonb('after_snapshot');

            $table->index(['election_id', 'occurred_at', 'id'], 'election_voter_roll_events_election_occurred_idx');
            $table->index(['election_voter_roll_version_id', 'occurred_at'], 'election_voter_roll_events_version_occurred_idx');
            $table->index('actor_user_id', 'election_voter_roll_events_actor_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_events
            ADD CONSTRAINT election_voter_roll_events_version_same_election_fk
            FOREIGN KEY (election_id, election_voter_roll_version_id)
            REFERENCES election_voter_roll_versions (election_id, id)
            ON DELETE RESTRICT
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_events
            ADD CONSTRAINT election_voter_roll_events_event_type_check
            CHECK (event_type IN (
                'roll_version_created',
                'entry_admitted',
                'entry_held_unresolved',
                'entry_removed',
                'draft_entry_deleted',
                'roll_version_frozen'
            ))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_events
            ADD CONSTRAINT election_voter_roll_events_subject_type_check
            CHECK (subject_type IN ('roll_version', 'roll_entry'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_events
            ADD CONSTRAINT election_voter_roll_events_authority_ref_non_blank_check
            CHECK (BTRIM(authority_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_events
            ADD CONSTRAINT election_voter_roll_events_change_reason_non_blank_check
            CHECK (change_reason IS NULL OR BTRIM(change_reason) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_events
            ADD CONSTRAINT election_voter_roll_events_before_snapshot_object_check
            CHECK (before_snapshot IS NULL OR jsonb_typeof(before_snapshot) = 'object')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_roll_events
            ADD CONSTRAINT election_voter_roll_events_after_snapshot_object_check
            CHECK (jsonb_typeof(after_snapshot) = 'object')
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_election_voter_roll_event_mutation()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                RAISE EXCEPTION 'Election voter roll audit events are immutable.';
            END;
            $$;

            CREATE TRIGGER election_voter_roll_events_immutability_trigger
            BEFORE UPDATE OR DELETE ON election_voter_roll_events
            FOR EACH ROW
            EXECUTE FUNCTION prevent_election_voter_roll_event_mutation();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS election_voter_roll_events_immutability_trigger ON election_voter_roll_events;
            DROP FUNCTION IF EXISTS prevent_election_voter_roll_event_mutation();
        SQL);

        Schema::dropIfExists('election_voter_roll_events');
    }
};
