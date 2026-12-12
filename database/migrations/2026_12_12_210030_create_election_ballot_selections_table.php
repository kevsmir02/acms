<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('election_ballot_selections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('election_id')
                ->constrained('elections')
                ->restrictOnDelete();
            $table->unsignedBigInteger('election_ballot_id');
            $table->unsignedBigInteger('election_position_id');
            $table->unsignedBigInteger('election_candidate_id');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(
                ['election_ballot_id', 'election_candidate_id'],
                'election_ballot_selections_ballot_candidate_unique',
            );
            $table->index(
                ['election_id', 'election_position_id', 'election_candidate_id'],
                'election_ballot_selections_tally_idx',
            );
        });

        DB::statement(<<<'SQL'
            ALTER TABLE election_ballot_selections
            ADD CONSTRAINT election_ballot_selections_ballot_scope_fk
            FOREIGN KEY (election_id, election_ballot_id)
            REFERENCES election_ballots (election_id, id)
            ON DELETE RESTRICT
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_ballot_selections
            ADD CONSTRAINT election_ballot_selections_position_scope_fk
            FOREIGN KEY (election_id, election_position_id)
            REFERENCES election_positions (election_id, id)
            ON DELETE RESTRICT
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_ballot_selections
            ADD CONSTRAINT election_ballot_selections_candidate_scope_fk
            FOREIGN KEY (election_id, election_position_id, election_candidate_id)
            REFERENCES election_candidates (election_id, election_position_id, id)
            ON DELETE RESTRICT
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_election_ballot_selection_mutation()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                RAISE EXCEPTION 'Cast election ballot selections are immutable and cannot be updated or deleted.';
            END;
            $$;

            CREATE TRIGGER election_ballot_selections_immutability_trigger
            BEFORE UPDATE OR DELETE ON election_ballot_selections
            FOR EACH ROW
            EXECUTE FUNCTION prevent_election_ballot_selection_mutation();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS election_ballot_selections_immutability_trigger ON election_ballot_selections;
            DROP FUNCTION IF EXISTS prevent_election_ballot_selection_mutation();
        SQL);

        Schema::dropIfExists('election_ballot_selections');
    }
};
