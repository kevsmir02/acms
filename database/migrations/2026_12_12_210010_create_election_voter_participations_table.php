<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('election_voter_participations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('election_id')
                ->constrained('elections')
                ->restrictOnDelete();
            $table->foreignId('member_id')
                ->constrained('members')
                ->restrictOnDelete();
            $table->unsignedBigInteger('voter_roll_version_id');
            $table->unsignedBigInteger('voter_roll_entry_id');
            $table->foreignId('submitted_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('confirmed_at');
            $table->string('receipt_reference', 64);
            $table->string('idempotency_key', 128);
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['election_id', 'member_id'], 'election_voter_participations_election_member_unique');
            $table->unique('receipt_reference', 'election_voter_participations_receipt_reference_unique');
            $table->index(['election_id', 'confirmed_at'], 'election_voter_participations_election_confirmed_idx');
            $table->index('member_id', 'election_voter_participations_member_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_participations
            ADD CONSTRAINT election_voter_participations_roll_version_scope_fk
            FOREIGN KEY (election_id, voter_roll_version_id)
            REFERENCES election_voter_roll_versions (election_id, id)
            ON DELETE RESTRICT
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_participations
            ADD CONSTRAINT election_voter_participations_roll_entry_scope_fk
            FOREIGN KEY (election_id, voter_roll_entry_id)
            REFERENCES election_voter_roll_entries (election_id, id)
            ON DELETE RESTRICT
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_participations
            ADD CONSTRAINT election_voter_participations_receipt_non_blank_check
            CHECK (BTRIM(receipt_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_voter_participations
            ADD CONSTRAINT election_voter_participations_idempotency_non_blank_check
            CHECK (BTRIM(idempotency_key) <> '')
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_election_voter_participation_mutation()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                RAISE EXCEPTION 'Election voter participation records are immutable and cannot be updated or deleted.';
            END;
            $$;

            CREATE TRIGGER election_voter_participations_immutability_trigger
            BEFORE UPDATE OR DELETE ON election_voter_participations
            FOR EACH ROW
            EXECUTE FUNCTION prevent_election_voter_participation_mutation();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS election_voter_participations_immutability_trigger ON election_voter_participations;
            DROP FUNCTION IF EXISTS prevent_election_voter_participation_mutation();
        SQL);

        Schema::dropIfExists('election_voter_participations');
    }
};
