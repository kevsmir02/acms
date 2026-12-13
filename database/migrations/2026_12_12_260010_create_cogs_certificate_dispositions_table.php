<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cogs_certificate_dispositions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cogs_certificate_id')
                ->constrained('cogs_certificates')
                ->restrictOnDelete();
            $table->string('disposition_type', 32);
            $table->foreignId('replacement_certificate_id')
                ->nullable()
                ->constrained('cogs_certificates')
                ->restrictOnDelete();
            $table->string('reason_category', 64);
            $table->string('disposition_reason', 1000);
            $table->string('authority_reference', 255);
            $table->string('evidence_summary', 1000);
            $table->foreignId('recorded_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('recorded_at');
            $table->char('original_artifact_sha256', 64);
            $table->string('idempotency_key', 128)->nullable();
            $table->char('request_fingerprint', 64);
            $table->timestampsTz();

            $table->unique('cogs_certificate_id', 'cogs_cert_dispositions_certificate_unique');
            $table->index(['disposition_type', 'recorded_at', 'id'], 'cogs_cert_dispositions_type_recorded_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificate_dispositions
            ADD CONSTRAINT cogs_cert_dispositions_type_check
            CHECK (disposition_type IN ('replaced', 'withdrawn'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificate_dispositions
            ADD CONSTRAINT cogs_cert_dispositions_replacement_consistency_check
            CHECK (
                (disposition_type = 'replaced' AND replacement_certificate_id IS NOT NULL AND replacement_certificate_id <> cogs_certificate_id)
                OR
                (disposition_type = 'withdrawn' AND replacement_certificate_id IS NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificate_dispositions
            ADD CONSTRAINT cogs_cert_dispositions_reason_category_check
            CHECK (
                (disposition_type = 'replaced' AND reason_category IN (
                    'typo_or_member_detail',
                    'control_assignment_correction',
                    'certificate_date_correction',
                    'other_authorized_correction'
                ))
                OR
                (disposition_type = 'withdrawn' AND reason_category IN (
                    'erroneous_issuance',
                    'eligibility_disputed',
                    'control_number_recalled',
                    'other_authorized_withdrawal'
                ))
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificate_dispositions
            ADD CONSTRAINT cogs_cert_dispositions_reason_non_blank_check
            CHECK (BTRIM(disposition_reason) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificate_dispositions
            ADD CONSTRAINT cogs_cert_dispositions_authority_ref_non_blank_check
            CHECK (BTRIM(authority_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificate_dispositions
            ADD CONSTRAINT cogs_cert_dispositions_evidence_summary_non_blank_check
            CHECK (BTRIM(evidence_summary) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificate_dispositions
            ADD CONSTRAINT cogs_cert_dispositions_original_sha256_length_check
            CHECK (CHAR_LENGTH(original_artifact_sha256) = 64)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificate_dispositions
            ADD CONSTRAINT cogs_cert_dispositions_request_fingerprint_length_check
            CHECK (CHAR_LENGTH(request_fingerprint) = 64)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificate_dispositions
            ADD CONSTRAINT cogs_cert_dispositions_idempotency_key_non_blank_check
            CHECK (idempotency_key IS NULL OR BTRIM(idempotency_key) <> '')
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX cogs_cert_dispositions_replacement_unique
            ON cogs_certificate_dispositions (replacement_certificate_id)
            WHERE replacement_certificate_id IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX cogs_cert_dispositions_idempotency_key_unique
            ON cogs_certificate_dispositions (idempotency_key)
            WHERE idempotency_key IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('cogs_certificate_dispositions');
    }
};
