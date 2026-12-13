<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('migration_source_freezes', function (Blueprint $table): void {
            $table->id();
            $table->string('dataset_id', 128)->unique();
            $table->foreignId('rehearsal_run_id')
                ->nullable()
                ->constrained('migration_rehearsal_runs')
                ->nullOnDelete();
            $table->foreignId('frozen_batch_id')
                ->constrained('legacy_import_batches')
                ->restrictOnDelete();
            $table->char('frozen_source_sha256', 64);
            $table->char('freeze_digest_sha256', 64);
            $table->string('authorization_reference', 128);
            $table->foreignId('frozen_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('frozen_at');
            $table->boolean('final_delta_applied')->default(false);
            $table->foreignId('final_delta_batch_id')
                ->nullable()
                ->constrained('legacy_import_batches')
                ->restrictOnDelete();
            $table->char('final_delta_manifest_sha256', 64)->nullable();
            $table->foreignId('final_delta_applied_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('final_delta_applied_at')->nullable();
            $table->boolean('is_synthetic')->default(true);
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE migration_source_freezes
            ADD CONSTRAINT migration_source_freezes_synthetic_check
            CHECK (is_synthetic = true)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_source_freezes
            ADD CONSTRAINT migration_source_freezes_identifiers_not_blank_check
            CHECK (BTRIM(dataset_id) <> '' AND BTRIM(authorization_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_source_freezes
            ADD CONSTRAINT migration_source_freezes_hashes_hex_check
            CHECK (
                frozen_source_sha256 ~ '^[0-9a-f]{64}$'
                AND freeze_digest_sha256 ~ '^[0-9a-f]{64}$'
                AND (final_delta_manifest_sha256 IS NULL OR final_delta_manifest_sha256 ~ '^[0-9a-f]{64}$')
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_source_freezes
            ADD CONSTRAINT migration_source_freezes_final_delta_check
            CHECK (
                (final_delta_applied = false AND final_delta_manifest_sha256 IS NULL AND final_delta_applied_at IS NULL)
                OR (final_delta_applied = true AND final_delta_manifest_sha256 IS NOT NULL AND final_delta_applied_at IS NOT NULL)
            )
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('migration_source_freezes');
    }
};
