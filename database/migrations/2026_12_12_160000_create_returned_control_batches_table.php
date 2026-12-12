<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('returned_control_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('batch_label', 255);
            $table->string('return_source', 255);
            $table->string('return_source_reference', 500)->nullable();
            $table->string('source_format', 16);
            $table->string('source_filename', 255)->nullable();
            $table->char('source_sha256', 64);
            $table->unsignedInteger('source_size_bytes');
            $table->string('batch_status', 32);
            $table->unsignedInteger('tab_count');
            $table->unsignedInteger('total_row_count');
            $table->unsignedInteger('ready_for_review_count');
            $table->unsignedInteger('held_count');
            $table->unsignedInteger('unsupported_count');
            $table->unsignedInteger('multi_report_row_count')->default(0);
            $table->unsignedInteger('repeated_control_row_count')->default(0);
            $table->jsonb('tab_summaries')->default('[]');
            $table->jsonb('period_summaries')->default('[]');
            $table->text('provenance_notes')->nullable();
            $table->foreignId('staged_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('staged_at');
            $table->string('idempotency_key', 128)->nullable();
            $table->char('submission_fingerprint', 64);
            $table->timestampsTz();

            $table->unique('submission_fingerprint', 'returned_control_batches_submission_fingerprint_unique');
            $table->index(['staged_at', 'id'], 'returned_control_batches_staged_at_id_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batches
            ADD CONSTRAINT returned_control_batches_label_non_blank_check
            CHECK (BTRIM(batch_label) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batches
            ADD CONSTRAINT returned_control_batches_return_source_non_blank_check
            CHECK (BTRIM(return_source) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batches
            ADD CONSTRAINT returned_control_batches_source_ref_non_blank_check
            CHECK (return_source_reference IS NULL OR BTRIM(return_source_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batches
            ADD CONSTRAINT returned_control_batches_source_format_check
            CHECK (source_format IN ('json', 'csv'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batches
            ADD CONSTRAINT returned_control_batches_source_filename_non_blank_check
            CHECK (source_filename IS NULL OR BTRIM(source_filename) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batches
            ADD CONSTRAINT returned_control_batches_source_sha256_len_check
            CHECK (CHAR_LENGTH(source_sha256) = 64)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batches
            ADD CONSTRAINT returned_control_batches_source_size_positive_check
            CHECK (source_size_bytes > 0)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batches
            ADD CONSTRAINT returned_control_batches_status_check
            CHECK (batch_status IN ('staged'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batches
            ADD CONSTRAINT returned_control_batches_counts_consistent_check
            CHECK (
                tab_count > 0
                AND total_row_count > 0
                AND ready_for_review_count + held_count + unsupported_count = total_row_count
                AND multi_report_row_count <= total_row_count
                AND repeated_control_row_count <= total_row_count
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batches
            ADD CONSTRAINT returned_control_batches_tab_summaries_array_check
            CHECK (jsonb_typeof(tab_summaries) = 'array')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batches
            ADD CONSTRAINT returned_control_batches_period_summaries_array_check
            CHECK (jsonb_typeof(period_summaries) = 'array')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batches
            ADD CONSTRAINT returned_control_batches_provenance_notes_non_blank_check
            CHECK (provenance_notes IS NULL OR BTRIM(provenance_notes) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batches
            ADD CONSTRAINT returned_control_batches_idempotency_key_non_blank_check
            CHECK (idempotency_key IS NULL OR BTRIM(idempotency_key) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batches
            ADD CONSTRAINT returned_control_batches_fingerprint_len_check
            CHECK (CHAR_LENGTH(submission_fingerprint) = 64)
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX returned_control_batches_idempotency_key_unique
            ON returned_control_batches (idempotency_key)
            WHERE idempotency_key IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('returned_control_batches');
    }
};
