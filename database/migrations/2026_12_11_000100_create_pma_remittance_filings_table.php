<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pma_remittance_filings', function (Blueprint $table): void {
            $table->id();
            $table->string('evidence_mode', 32);
            $table->string('report_reference', 128);
            $table->date('remittance_date')->nullable();
            $table->boolean('remittance_date_unknown')->default(false);
            $table->date('filing_date')->nullable();
            $table->boolean('filing_date_unknown')->default(false);

            $table->string('artifact_disk', 64)->nullable();
            $table->string('artifact_storage_key', 255)->nullable();
            $table->string('artifact_original_filename', 255)->nullable();
            $table->string('artifact_mime_type', 128)->nullable();
            $table->unsignedBigInteger('artifact_size_bytes')->nullable();
            $table->char('artifact_sha256', 64)->nullable();

            $table->string('external_custody_location', 255)->nullable();
            $table->string('external_evidence_reference', 500)->nullable();
            $table->string('external_reference_attribution', 500)->nullable();

            $table->string('provenance_notes', 2000)->nullable();
            $table->foreignId('recorded_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('recorded_at');

            $table->string('idempotency_key', 128)->nullable();
            $table->char('evidence_fingerprint', 64);
            $table->timestampsTz();

            $table->unique('evidence_fingerprint', 'pma_remittance_filings_evidence_fingerprint_unique');
            $table->index(['recorded_at', 'id'], 'pma_remittance_filings_recorded_at_id_idx');
            $table->index('report_reference', 'pma_remittance_filings_report_reference_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filings
            ADD CONSTRAINT pma_remittance_filings_evidence_mode_check
            CHECK (evidence_mode IN ('private_artifact', 'external_reference'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filings
            ADD CONSTRAINT pma_remittance_filings_report_reference_non_blank_check
            CHECK (BTRIM(report_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filings
            ADD CONSTRAINT pma_remittance_filings_remittance_date_exclusivity_check
            CHECK (
                (remittance_date IS NOT NULL AND remittance_date_unknown = false)
                OR (remittance_date IS NULL AND remittance_date_unknown = true)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filings
            ADD CONSTRAINT pma_remittance_filings_filing_date_exclusivity_check
            CHECK (
                (filing_date IS NOT NULL AND filing_date_unknown = false)
                OR (filing_date IS NULL AND filing_date_unknown = true)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filings
            ADD CONSTRAINT pma_remittance_filings_provenance_notes_non_blank_check
            CHECK (provenance_notes IS NULL OR BTRIM(provenance_notes) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filings
            ADD CONSTRAINT pma_remittance_filings_idempotency_key_non_blank_check
            CHECK (idempotency_key IS NULL OR BTRIM(idempotency_key) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filings
            ADD CONSTRAINT pma_remittance_filings_evidence_fingerprint_length_check
            CHECK (CHAR_LENGTH(evidence_fingerprint) = 64)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filings
            ADD CONSTRAINT pma_remittance_filings_evidence_payload_check
            CHECK (
                (
                    evidence_mode = 'private_artifact'
                    AND artifact_disk IS NOT NULL AND BTRIM(artifact_disk) <> ''
                    AND artifact_storage_key IS NOT NULL AND BTRIM(artifact_storage_key) <> ''
                    AND artifact_original_filename IS NOT NULL AND BTRIM(artifact_original_filename) <> ''
                    AND artifact_mime_type IS NOT NULL AND BTRIM(artifact_mime_type) <> ''
                    AND artifact_size_bytes IS NOT NULL AND artifact_size_bytes > 0
                    AND artifact_sha256 IS NOT NULL AND CHAR_LENGTH(artifact_sha256) = 64
                    AND external_custody_location IS NULL
                    AND external_evidence_reference IS NULL
                    AND external_reference_attribution IS NULL
                )
                OR (
                    evidence_mode = 'external_reference'
                    AND artifact_disk IS NULL
                    AND artifact_storage_key IS NULL
                    AND artifact_original_filename IS NULL
                    AND artifact_mime_type IS NULL
                    AND artifact_size_bytes IS NULL
                    AND artifact_sha256 IS NULL
                    AND external_custody_location IS NOT NULL AND BTRIM(external_custody_location) <> ''
                    AND external_evidence_reference IS NOT NULL AND BTRIM(external_evidence_reference) <> ''
                    AND external_reference_attribution IS NOT NULL AND BTRIM(external_reference_attribution) <> ''
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX pma_remittance_filings_idempotency_key_unique
            ON pma_remittance_filings (idempotency_key)
            WHERE idempotency_key IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('pma_remittance_filings');
    }
};
