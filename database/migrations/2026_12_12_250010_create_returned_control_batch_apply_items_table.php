<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('returned_control_batch_apply_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('apply_run_id')
                ->constrained('returned_control_batch_apply_runs')
                ->restrictOnDelete();
            $table->foreignId('batch_id')
                ->constrained('returned_control_batches')
                ->restrictOnDelete();
            $table->foreignId('batch_row_id')
                ->constrained('returned_control_batch_rows')
                ->restrictOnDelete();
            $table->string('outcome', 32);
            $table->string('reason_code', 64)->nullable();
            $table->text('outcome_message');
            $table->foreignId('returned_control_number_id')
                ->nullable()
                ->constrained('returned_control_numbers')
                ->restrictOnDelete();
            $table->foreignId('cogs_certificate_id')
                ->nullable()
                ->constrained('cogs_certificates')
                ->restrictOnDelete();
            $table->jsonb('details')->default('{}');
            $table->timestampTz('processed_at');
            $table->timestampsTz();

            $table->unique(['apply_run_id', 'batch_row_id'], 'returned_control_batch_apply_items_run_row_unique');
            $table->index(['apply_run_id', 'id'], 'returned_control_batch_apply_items_run_id_idx');
            $table->index(['batch_row_id', 'processed_at', 'id'], 'returned_control_batch_apply_items_row_processed_idx');
            $table->index(['batch_id', 'outcome', 'id'], 'returned_control_batch_apply_items_batch_outcome_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_apply_items
            ADD CONSTRAINT returned_control_batch_apply_items_outcome_check
            CHECK (outcome IN ('applied', 'unchanged', 'conflicted', 'failed'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_apply_items
            ADD CONSTRAINT returned_control_batch_apply_items_reason_non_blank_check
            CHECK (reason_code IS NULL OR BTRIM(reason_code) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_apply_items
            ADD CONSTRAINT returned_control_batch_apply_items_message_non_blank_check
            CHECK (BTRIM(outcome_message) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_apply_items
            ADD CONSTRAINT returned_control_batch_apply_items_details_object_check
            CHECK (jsonb_typeof(details) = 'object')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_apply_items
            ADD CONSTRAINT returned_control_batch_apply_items_outcome_linkage_check
            CHECK (
                (
                    outcome IN ('applied', 'unchanged')
                    AND returned_control_number_id IS NOT NULL
                    AND cogs_certificate_id IS NOT NULL
                )
                OR (
                    outcome IN ('conflicted', 'failed')
                    AND cogs_certificate_id IS NULL
                )
            )
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('returned_control_batch_apply_items');
    }
};
