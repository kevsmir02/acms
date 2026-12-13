<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_media_recovery_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversion_run_id')
                ->constrained('legacy_conversion_runs')
                ->restrictOnDelete();
            $table->foreignId('batch_id')
                ->constrained('legacy_import_batches')
                ->restrictOnDelete();
            $table->foreignId('media_artifact_id')
                ->nullable()
                ->constrained('legacy_media_artifacts')
                ->restrictOnDelete();
            $table->string('manifest_entry_key', 256);
            $table->string('media_category', 32);
            $table->string('source_relative_path', 512);
            $table->string('original_basename', 255);
            $table->integer('content_version')->default(1);
            $table->string('run_action', 32);
            $table->string('disposition', 48);
            $table->string('reason_code', 64)->nullable();
            $table->text('summary');
            $table->char('expected_sha256', 64)->nullable();
            $table->char('actual_sha256', 64)->nullable();
            $table->jsonb('metadata')->default(DB::raw("'{}'::jsonb"));
            $table->timestampTz('processed_at');
            $table->timestampsTz();

            $table->unique(
                ['conversion_run_id', 'manifest_entry_key'],
                'legacy_media_recovery_items_run_entry_unique',
            );
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_media_recovery_items
            ADD CONSTRAINT legacy_media_recovery_items_category_check
            CHECK (media_category IN ('proof', 'portrait', 'candidate_media'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_media_recovery_items
            ADD CONSTRAINT legacy_media_recovery_items_action_check
            CHECK (
                run_action IN (
                    'archived',
                    'reused',
                    'held_missing',
                    'held_wrong_owner',
                    'held_conflicting_owner',
                    'held_unbound',
                    'rejected_corrupt'
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_media_recovery_items
            ADD CONSTRAINT legacy_media_recovery_items_disposition_check
            CHECK (
                disposition IN (
                    'recovered',
                    'unbound',
                    'absent_original',
                    'wrong_owner',
                    'conflicting_owner',
                    'corrupt_payload'
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_media_recovery_items
            ADD CONSTRAINT legacy_media_recovery_items_hashes_hex_check
            CHECK (
                (expected_sha256 IS NULL OR expected_sha256 ~ '^[0-9a-f]{64}$')
                AND (actual_sha256 IS NULL OR actual_sha256 ~ '^[0-9a-f]{64}$')
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_media_recovery_items
            ADD CONSTRAINT legacy_media_recovery_items_metadata_object_check
            CHECK (jsonb_typeof(metadata) = 'object')
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX legacy_media_recovery_items_artifact_idx
            ON legacy_media_recovery_items (media_artifact_id, processed_at DESC, id DESC)
            WHERE media_artifact_id IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_media_recovery_items');
    }
};
