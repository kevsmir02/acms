<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cogs_certificates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_id')
                ->constrained('members')
                ->restrictOnDelete();
            $table->foreignId('fiscal_year_id')
                ->constrained('fiscal_years')
                ->restrictOnDelete();
            $table->foreignId('returned_control_number_id')
                ->constrained('returned_control_numbers')
                ->restrictOnDelete();
            $table->string('control_number_literal', 255);
            $table->string('control_number_normalized', 255);
            $table->foreignId('prc_licence_verification_id')
                ->constrained('prc_licence_verifications')
                ->restrictOnDelete();
            $table->string('specimen_mode', 32)->default('synthetic_specimen');
            $table->timestampTz('control_encoded_at');
            $table->date('certificate_date');
            $table->date('expires_on');
            $table->timestampTz('issued_at');
            $table->foreignId('issued_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('artifact_disk', 64);
            $table->string('artifact_storage_key', 255);
            $table->string('artifact_filename', 255);
            $table->string('artifact_mime_type', 100);
            $table->unsignedBigInteger('artifact_size_bytes');
            $table->char('artifact_sha256', 64);
            $table->timestampTz('artifact_verified_at');
            $table->jsonb('rendered_inputs_snapshot');
            $table->jsonb('eligibility_basis_snapshot');
            $table->string('idempotency_key', 128)->nullable();
            $table->char('request_fingerprint', 64);
            $table->timestampsTz();

            $table->unique('returned_control_number_id', 'cogs_certificates_returned_control_unique');
            $table->unique('control_number_normalized', 'cogs_certificates_control_normalized_unique');
            $table->unique(['member_id', 'fiscal_year_id'], 'cogs_certificates_member_fiscal_year_unique');
            $table->unique('artifact_storage_key', 'cogs_certificates_artifact_storage_key_unique');
            $table->index(['fiscal_year_id', 'issued_at', 'id'], 'cogs_certificates_fy_issued_at_id_idx');
            $table->index(['issued_at', 'id'], 'cogs_certificates_issued_at_id_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_control_literal_non_blank_check
            CHECK (BTRIM(control_number_literal) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_control_normalized_non_blank_check
            CHECK (BTRIM(control_number_normalized) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_specimen_mode_check
            CHECK (specimen_mode IN ('synthetic_specimen'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_expires_on_may_31_check
            CHECK (EXTRACT(MONTH FROM expires_on) = 5 AND EXTRACT(DAY FROM expires_on) = 31)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_artifact_disk_non_blank_check
            CHECK (BTRIM(artifact_disk) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_artifact_key_non_blank_check
            CHECK (BTRIM(artifact_storage_key) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_artifact_filename_non_blank_check
            CHECK (BTRIM(artifact_filename) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_artifact_mime_pdf_check
            CHECK (artifact_mime_type = 'application/pdf')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_artifact_size_positive_check
            CHECK (artifact_size_bytes > 0)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_artifact_sha256_length_check
            CHECK (CHAR_LENGTH(artifact_sha256) = 64)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_rendered_inputs_object_check
            CHECK (jsonb_typeof(rendered_inputs_snapshot) = 'object')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_eligibility_basis_object_check
            CHECK (jsonb_typeof(eligibility_basis_snapshot) = 'object')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_idempotency_key_non_blank_check
            CHECK (idempotency_key IS NULL OR BTRIM(idempotency_key) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_request_fingerprint_length_check
            CHECK (CHAR_LENGTH(request_fingerprint) = 64)
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX cogs_certificates_idempotency_key_unique
            ON cogs_certificates (idempotency_key)
            WHERE idempotency_key IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('cogs_certificates');
    }
};
