<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('election_candidates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('election_id')
                ->constrained('elections')
                ->restrictOnDelete();
            $table->unsignedBigInteger('election_position_id');
            $table->foreignId('member_id')
                ->nullable()
                ->constrained('members')
                ->restrictOnDelete();
            $table->string('display_name', 180);
            $table->string('candidate_code', 64)->nullable();
            $table->string('status', 32)->default('active');
            $table->unsignedBigInteger('replaced_by_candidate_id')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('approval_source', 255);
            $table->string('approval_reference', 255);
            $table->timestampTz('status_changed_at')->nullable();
            $table->string('status_change_reason', 1000)->nullable();
            $table->string('status_change_authority_reference', 255)->nullable();
            $table->foreignId('created_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('updated_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(
                ['election_id', 'election_position_id', 'id'],
                'election_candidates_election_position_id_unique',
            );

            $table->foreign(['election_id', 'election_position_id'], 'election_candidates_position_scope_fk')
                ->references(['election_id', 'id'])
                ->on('election_positions')
                ->restrictOnDelete();

            $table->foreign(
                ['election_id', 'election_position_id', 'replaced_by_candidate_id'],
                'election_candidates_replacement_scope_fk',
            )
                ->references(['election_id', 'election_position_id', 'id'])
                ->on('election_candidates')
                ->restrictOnDelete();

            $table->index(
                ['election_id', 'election_position_id', 'sort_order', 'id'],
                'election_candidates_position_sort_idx',
            );
            $table->index('member_id', 'election_candidates_member_id_idx');
        });

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX election_candidates_active_position_member_unique
            ON election_candidates (election_id, election_position_id, member_id)
            WHERE status = 'active' AND member_id IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX election_candidates_active_position_name_ci_unique
            ON election_candidates (election_id, election_position_id, LOWER(BTRIM(display_name)))
            WHERE status = 'active'
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX election_candidates_replaced_by_unique
            ON election_candidates (replaced_by_candidate_id)
            WHERE replaced_by_candidate_id IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_candidates
            ADD CONSTRAINT election_candidates_display_name_non_blank_check
            CHECK (BTRIM(display_name) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_candidates
            ADD CONSTRAINT election_candidates_candidate_code_non_blank_check
            CHECK (candidate_code IS NULL OR BTRIM(candidate_code) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_candidates
            ADD CONSTRAINT election_candidates_approval_source_non_blank_check
            CHECK (BTRIM(approval_source) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_candidates
            ADD CONSTRAINT election_candidates_approval_reference_non_blank_check
            CHECK (BTRIM(approval_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_candidates
            ADD CONSTRAINT election_candidates_sort_order_non_negative_check
            CHECK (sort_order >= 0)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_candidates
            ADD CONSTRAINT election_candidates_status_check
            CHECK (status IN ('active', 'replaced', 'withdrawn'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_candidates
            ADD CONSTRAINT election_candidates_not_self_replaced_check
            CHECK (replaced_by_candidate_id IS NULL OR replaced_by_candidate_id <> id)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE election_candidates
            ADD CONSTRAINT election_candidates_status_metadata_check
            CHECK (
                (
                    status = 'active'
                    AND replaced_by_candidate_id IS NULL
                    AND status_changed_at IS NULL
                    AND status_change_reason IS NULL
                    AND status_change_authority_reference IS NULL
                )
                OR (
                    status = 'replaced'
                    AND replaced_by_candidate_id IS NOT NULL
                    AND status_changed_at IS NOT NULL
                    AND status_change_reason IS NOT NULL AND BTRIM(status_change_reason) <> ''
                    AND status_change_authority_reference IS NOT NULL AND BTRIM(status_change_authority_reference) <> ''
                )
                OR (
                    status = 'withdrawn'
                    AND replaced_by_candidate_id IS NULL
                    AND status_changed_at IS NOT NULL
                    AND status_change_reason IS NOT NULL AND BTRIM(status_change_reason) <> ''
                    AND status_change_authority_reference IS NOT NULL AND BTRIM(status_change_authority_reference) <> ''
                )
            )
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('election_candidates');
    }
};
