<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('election_ballots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('election_id')
                ->constrained('elections')
                ->restrictOnDelete();
            $table->uuid('ballot_uuid');
            $table->timestampTz('submitted_at');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique('ballot_uuid', 'election_ballots_ballot_uuid_unique');
            $table->unique(['election_id', 'id'], 'election_ballots_election_id_id_unique');
            $table->index(['election_id', 'submitted_at'], 'election_ballots_election_submitted_idx');
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_election_ballot_mutation()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                RAISE EXCEPTION 'Cast election ballots are immutable and cannot be updated or deleted.';
            END;
            $$;

            CREATE TRIGGER election_ballots_immutability_trigger
            BEFORE UPDATE OR DELETE ON election_ballots
            FOR EACH ROW
            EXECUTE FUNCTION prevent_election_ballot_mutation();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS election_ballots_immutability_trigger ON election_ballots;
            DROP FUNCTION IF EXISTS prevent_election_ballot_mutation();
        SQL);

        Schema::dropIfExists('election_ballots');
    }
};
