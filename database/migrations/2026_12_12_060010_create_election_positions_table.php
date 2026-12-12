<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('election_positions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('election_id')
                ->constrained('elections')
                ->restrictOnDelete();
            $table->string('title', 120);
            $table->unsignedSmallInteger('seat_count');
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('authority_reference', 255);
            $table->boolean('is_active')->default(true);
            $table->timestampTz('deactivated_at')->nullable();
            $table->foreignId('created_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('updated_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['election_id', 'id'], 'election_positions_election_id_id_unique');
            $table->index(['election_id', 'sort_order', 'id'], 'election_positions_election_sort_idx');
        });

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX election_positions_election_active_title_ci_unique
            ON election_positions (election_id, LOWER(BTRIM(title)))
            WHERE is_active = true
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_positions
            ADD CONSTRAINT election_positions_title_non_blank_check
            CHECK (BTRIM(title) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_positions
            ADD CONSTRAINT election_positions_seat_count_range_check
            CHECK (seat_count >= 1 AND seat_count <= 100)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_positions
            ADD CONSTRAINT election_positions_sort_order_non_negative_check
            CHECK (sort_order >= 0)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_positions
            ADD CONSTRAINT election_positions_authority_reference_non_blank_check
            CHECK (BTRIM(authority_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_positions
            ADD CONSTRAINT election_positions_active_state_check
            CHECK (
                (is_active = true AND deactivated_at IS NULL)
                OR (is_active = false AND deactivated_at IS NOT NULL)
            )
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('election_positions');
    }
};
