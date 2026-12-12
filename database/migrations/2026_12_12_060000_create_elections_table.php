<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('elections', function (Blueprint $table): void {
            $table->id();
            $table->string('election_code', 64);
            $table->string('title', 180);
            $table->string('scope_label', 120)->nullable();
            $table->string('authority_source', 255);
            $table->string('authority_reference', 255);
            $table->string('setup_notes', 2000)->nullable();
            $table->timestampTz('voting_opens_at');
            $table->timestampTz('voting_closes_at');
            $table->string('preparation_status', 32)->default('draft');
            $table->string('voting_status', 32)->default('disabled');
            $table->timestampTz('prepared_at')->nullable();
            $table->foreignId('prepared_by_user_id')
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

            $table->index(['voting_opens_at', 'id'], 'elections_voting_opens_at_id_idx');
            $table->index('preparation_status', 'elections_preparation_status_idx');
        });

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX elections_election_code_ci_unique
            ON elections (LOWER(BTRIM(election_code)))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE elections
            ADD CONSTRAINT elections_election_code_non_blank_check
            CHECK (BTRIM(election_code) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE elections
            ADD CONSTRAINT elections_title_non_blank_check
            CHECK (BTRIM(title) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE elections
            ADD CONSTRAINT elections_scope_label_non_blank_check
            CHECK (scope_label IS NULL OR BTRIM(scope_label) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE elections
            ADD CONSTRAINT elections_authority_source_non_blank_check
            CHECK (BTRIM(authority_source) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE elections
            ADD CONSTRAINT elections_authority_reference_non_blank_check
            CHECK (BTRIM(authority_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE elections
            ADD CONSTRAINT elections_setup_notes_non_blank_check
            CHECK (setup_notes IS NULL OR BTRIM(setup_notes) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE elections
            ADD CONSTRAINT elections_voting_window_order_check
            CHECK (voting_closes_at > voting_opens_at)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE elections
            ADD CONSTRAINT elections_preparation_status_check
            CHECK (preparation_status IN ('draft', 'prepared'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE elections
            ADD CONSTRAINT elections_voting_status_disabled_check
            CHECK (voting_status = 'disabled')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE elections
            ADD CONSTRAINT elections_preparation_metadata_check
            CHECK (
                (preparation_status = 'draft' AND prepared_at IS NULL AND prepared_by_user_id IS NULL)
                OR (preparation_status = 'prepared' AND prepared_at IS NOT NULL AND prepared_by_user_id IS NOT NULL)
            )
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('elections');
    }
};
