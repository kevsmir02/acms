<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('election_setup_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('election_id')
                ->constrained('elections')
                ->restrictOnDelete();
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

            $table->index(['election_id', 'occurred_at', 'id'], 'election_setup_events_election_occurred_idx');
            $table->index('actor_user_id', 'election_setup_events_actor_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE election_setup_events
            ADD CONSTRAINT election_setup_events_event_type_check
            CHECK (event_type IN (
                'election_created',
                'election_updated',
                'position_added',
                'position_updated',
                'position_deactivated',
                'candidate_added',
                'candidate_replaced',
                'candidate_withdrawn',
                'preparation_completed',
                'returned_to_draft'
            ))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_setup_events
            ADD CONSTRAINT election_setup_events_subject_type_check
            CHECK (subject_type IN ('election', 'position', 'candidate'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_setup_events
            ADD CONSTRAINT election_setup_events_authority_reference_non_blank_check
            CHECK (BTRIM(authority_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_setup_events
            ADD CONSTRAINT election_setup_events_change_reason_non_blank_check
            CHECK (change_reason IS NULL OR BTRIM(change_reason) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_setup_events
            ADD CONSTRAINT election_setup_events_before_snapshot_object_check
            CHECK (before_snapshot IS NULL OR jsonb_typeof(before_snapshot) = 'object')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_setup_events
            ADD CONSTRAINT election_setup_events_after_snapshot_object_check
            CHECK (jsonb_typeof(after_snapshot) = 'object')
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('election_setup_events');
    }
};
