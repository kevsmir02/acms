<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prc_licence_verifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_id')
                ->constrained('members')
                ->restrictOnDelete();
            $table->string('verification_status', 32);
            $table->string('verified_prc_number', 64)->nullable();
            $table->date('verified_expiry_date')->nullable();
            $table->string('evidence_source', 255);
            $table->string('external_evidence_reference', 500);
            $table->string('verification_notes', 2000)->nullable();
            $table->foreignId('verified_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('verified_at');
            $table->string('idempotency_key', 128)->nullable();
            $table->timestampsTz();

            $table->index(['member_id', 'verified_at', 'id'], 'prc_licence_verifications_member_latest_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE prc_licence_verifications
            ADD CONSTRAINT prc_licence_verifications_status_check
            CHECK (verification_status IN ('verified', 'requires_review', 'rejected'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE prc_licence_verifications
            ADD CONSTRAINT prc_licence_verifications_verified_expiry_required_check
            CHECK (
                (verification_status = 'verified' AND verified_expiry_date IS NOT NULL)
                OR verification_status IN ('requires_review', 'rejected')
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE prc_licence_verifications
            ADD CONSTRAINT prc_licence_verifications_evidence_source_non_blank_check
            CHECK (BTRIM(evidence_source) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE prc_licence_verifications
            ADD CONSTRAINT prc_licence_verifications_external_reference_non_blank_check
            CHECK (BTRIM(external_evidence_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE prc_licence_verifications
            ADD CONSTRAINT prc_licence_verifications_prc_number_non_blank_check
            CHECK (verified_prc_number IS NULL OR BTRIM(verified_prc_number) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE prc_licence_verifications
            ADD CONSTRAINT prc_licence_verifications_notes_non_blank_check
            CHECK (verification_notes IS NULL OR BTRIM(verification_notes) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE prc_licence_verifications
            ADD CONSTRAINT prc_licence_verifications_idempotency_key_non_blank_check
            CHECK (idempotency_key IS NULL OR BTRIM(idempotency_key) <> '')
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX prc_licence_verifications_idempotency_key_unique
            ON prc_licence_verifications (idempotency_key)
            WHERE idempotency_key IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('prc_licence_verifications');
    }
};
