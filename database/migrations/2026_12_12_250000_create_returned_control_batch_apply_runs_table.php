<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('returned_control_batch_apply_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')
                ->constrained('returned_control_batches')
                ->restrictOnDelete();
            $table->foreignId('applied_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('status', 32);
            $table->jsonb('selected_row_ids')->default('[]');
            $table->unsignedInteger('selected_row_count');
            $table->unsignedInteger('processed_row_count')->default(0);
            $table->unsignedInteger('applied_count')->default(0);
            $table->unsignedInteger('unchanged_count')->default(0);
            $table->unsignedInteger('conflicted_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->unsignedBigInteger('last_processed_row_id')->nullable();
            $table->text('interruption_reason')->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->string('idempotency_key', 128)->nullable();
            $table->char('request_fingerprint', 64);
            $table->timestampsTz();

            $table->index(['batch_id', 'started_at', 'id'], 'returned_control_batch_apply_runs_batch_started_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_apply_runs
            ADD CONSTRAINT returned_control_batch_apply_runs_status_check
            CHECK (status IN ('running', 'completed', 'interrupted', 'failed'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_apply_runs
            ADD CONSTRAINT returned_control_batch_apply_runs_selected_ids_check
            CHECK (
                jsonb_typeof(selected_row_ids) = 'array'
                AND jsonb_array_length(selected_row_ids) = selected_row_count
                AND selected_row_count > 0
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_apply_runs
            ADD CONSTRAINT returned_control_batch_apply_runs_counts_check
            CHECK (
                processed_row_count <= selected_row_count
                AND applied_count + unchanged_count + conflicted_count + failed_count = processed_row_count
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_apply_runs
            ADD CONSTRAINT returned_control_batch_apply_runs_status_timestamps_check
            CHECK (
                (status = 'running' AND finished_at IS NULL)
                OR (status IN ('completed', 'interrupted', 'failed') AND finished_at IS NOT NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_apply_runs
            ADD CONSTRAINT returned_control_batch_apply_runs_interruption_reason_non_blank_check
            CHECK (interruption_reason IS NULL OR BTRIM(interruption_reason) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_apply_runs
            ADD CONSTRAINT returned_control_batch_apply_runs_idempotency_key_non_blank_check
            CHECK (idempotency_key IS NULL OR BTRIM(idempotency_key) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_apply_runs
            ADD CONSTRAINT returned_control_batch_apply_runs_fingerprint_len_check
            CHECK (CHAR_LENGTH(request_fingerprint) = 64)
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX returned_control_batch_apply_runs_idempotency_key_unique
            ON returned_control_batch_apply_runs (idempotency_key)
            WHERE idempotency_key IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('returned_control_batch_apply_runs');
    }
};
