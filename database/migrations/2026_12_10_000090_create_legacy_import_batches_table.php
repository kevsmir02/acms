<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_import_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('dataset_id', 128);
            $table->string('source_label', 255);
            $table->char('source_sha256', 64);
            $table->boolean('is_synthetic');
            $table->timestampTz('staged_at')->nullable();
            $table->foreignId('initiated_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('status', 16);
            $table->integer('source_record_count')->default(0);
            $table->integer('staged_record_count')->default(0);
            $table->integer('converted_record_count')->default(0);
            $table->timestampsTz();

            $table->unique(
                ['dataset_id', 'source_sha256'],
                'legacy_import_batches_dataset_sha_unique',
            );
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_import_batches
            ADD CONSTRAINT legacy_import_batches_dataset_id_not_blank_check
            CHECK (BTRIM(dataset_id) <> '' AND BTRIM(source_label) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_import_batches
            ADD CONSTRAINT legacy_import_batches_source_sha256_hex_check
            CHECK (source_sha256 ~ '^[0-9a-f]{64}$')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_import_batches
            ADD CONSTRAINT legacy_import_batches_status_check
            CHECK (status IN ('staging', 'staged', 'failed'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_import_batches
            ADD CONSTRAINT legacy_import_batches_staged_at_state_check
            CHECK (
                (status = 'staged' AND staged_at IS NOT NULL)
                OR status IN ('staging', 'failed')
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_import_batches
            ADD CONSTRAINT legacy_import_batches_counts_check
            CHECK (
                source_record_count >= 0
                AND staged_record_count >= 0
                AND converted_record_count >= 0
                AND converted_record_count <= staged_record_count
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX legacy_import_batches_dataset_staged_idx
            ON legacy_import_batches (dataset_id, staged_at DESC, id DESC)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_import_batches');
    }
};
