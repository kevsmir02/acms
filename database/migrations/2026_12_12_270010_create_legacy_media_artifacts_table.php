<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_media_artifacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')
                ->constrained('legacy_import_batches')
                ->restrictOnDelete();
            $table->foreignId('last_conversion_run_id')
                ->constrained('legacy_conversion_runs')
                ->restrictOnDelete();
            $table->string('legacy_source_dataset', 128);
            $table->string('manifest_entry_key', 256);
            $table->string('media_category', 32);
            $table->string('source_collection', 128)->nullable();
            $table->string('source_record_ref', 128)->nullable();
            $table->string('source_relative_path', 512);
            $table->string('original_basename', 255);
            $table->string('normalized_basename', 255);
            $table->integer('content_version')->default(1);
            $table->string('source_version', 64);
            $table->string('claimed_owner_legacy_ref', 128)->nullable();
            $table->foreignId('owner_member_id')
                ->nullable()
                ->constrained('members')
                ->restrictOnDelete();
            $table->foreignId('owner_identity_candidate_id')
                ->nullable()
                ->constrained('legacy_identity_candidates')
                ->restrictOnDelete();
            $table->foreignId('linked_payment_submission_id')
                ->nullable()
                ->constrained('payment_submissions')
                ->restrictOnDelete();
            $table->foreignId('linked_payment_review_attempt_id')
                ->nullable()
                ->constrained('payment_review_attempts')
                ->restrictOnDelete();
            $table->foreignId('linked_election_candidate_id')
                ->nullable()
                ->constrained('election_candidates')
                ->restrictOnDelete();
            $table->string('disposition', 48);
            $table->boolean('is_restricted')->default(true);
            $table->boolean('is_historical_read_only')->default(true);
            $table->char('expected_sha256', 64)->nullable();
            $table->char('actual_sha256', 64)->nullable();
            $table->string('storage_disk', 64)->nullable();
            $table->string('storage_key', 255)->nullable();
            $table->string('detected_mime_type', 128)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('disposition_reason_code', 64)->nullable();
            $table->text('disposition_summary');
            $table->jsonb('provenance_metadata')->default(DB::raw("'{}'::jsonb"));
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();

            $table->unique(
                ['legacy_source_dataset', 'manifest_entry_key'],
                'legacy_media_artifacts_dataset_entry_unique',
            );
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_media_artifacts
            ADD CONSTRAINT legacy_media_artifacts_category_check
            CHECK (media_category IN ('proof', 'portrait', 'candidate_media'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_media_artifacts
            ADD CONSTRAINT legacy_media_artifacts_disposition_check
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
            ALTER TABLE legacy_media_artifacts
            ADD CONSTRAINT legacy_media_artifacts_identifiers_not_blank_check
            CHECK (
                BTRIM(legacy_source_dataset) <> ''
                AND BTRIM(manifest_entry_key) <> ''
                AND BTRIM(source_relative_path) <> ''
                AND BTRIM(original_basename) <> ''
                AND BTRIM(normalized_basename) <> ''
                AND BTRIM(source_version) <> ''
                AND BTRIM(disposition_summary) <> ''
                AND content_version >= 1
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_media_artifacts
            ADD CONSTRAINT legacy_media_artifacts_restriction_check
            CHECK (
                (disposition = 'recovered' AND is_restricted = false AND owner_member_id IS NOT NULL)
                OR (disposition <> 'recovered' AND is_restricted = true)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_media_artifacts
            ADD CONSTRAINT legacy_media_artifacts_hashes_hex_check
            CHECK (
                (expected_sha256 IS NULL OR expected_sha256 ~ '^[0-9a-f]{64}$')
                AND (actual_sha256 IS NULL OR actual_sha256 ~ '^[0-9a-f]{64}$')
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_media_artifacts
            ADD CONSTRAINT legacy_media_artifacts_storage_integrity_check
            CHECK (
                (
                    disposition IN ('recovered', 'unbound')
                    AND storage_disk IS NOT NULL AND BTRIM(storage_disk) <> ''
                    AND storage_key IS NOT NULL AND BTRIM(storage_key) <> ''
                    AND detected_mime_type IN ('image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf')
                    AND size_bytes IS NOT NULL AND size_bytes > 0
                    AND actual_sha256 IS NOT NULL
                    AND verified_at IS NOT NULL
                )
                OR (
                    disposition IN ('absent_original', 'corrupt_payload')
                    AND storage_disk IS NULL
                    AND storage_key IS NULL
                    AND verified_at IS NULL
                )
                OR (
                    disposition IN ('wrong_owner', 'conflicting_owner')
                    AND owner_member_id IS NULL
                    AND (
                        (storage_disk IS NULL AND storage_key IS NULL AND verified_at IS NULL)
                        OR (
                            storage_disk IS NOT NULL AND BTRIM(storage_disk) <> ''
                            AND storage_key IS NOT NULL AND BTRIM(storage_key) <> ''
                            AND detected_mime_type IN ('image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf')
                            AND size_bytes IS NOT NULL AND size_bytes > 0
                            AND actual_sha256 IS NOT NULL
                            AND verified_at IS NOT NULL
                        )
                    )
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_media_artifacts
            ADD CONSTRAINT legacy_media_artifacts_category_mime_check
            CHECK (
                detected_mime_type IS NULL
                OR media_category = 'proof'
                OR detected_mime_type <> 'application/pdf'
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_media_artifacts
            ADD CONSTRAINT legacy_media_artifacts_metadata_object_check
            CHECK (jsonb_typeof(provenance_metadata) = 'object')
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX legacy_media_artifacts_storage_key_unique
            ON legacy_media_artifacts (storage_disk, storage_key)
            WHERE storage_disk IS NOT NULL AND storage_key IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX legacy_media_artifacts_batch_disposition_idx
            ON legacy_media_artifacts (batch_id, media_category, disposition, id)
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX legacy_media_artifacts_basename_version_idx
            ON legacy_media_artifacts (legacy_source_dataset, media_category, normalized_basename, content_version)
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX legacy_media_artifacts_owner_idx
            ON legacy_media_artifacts (owner_member_id, disposition)
            WHERE owner_member_id IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_media_artifacts');
    }
};
