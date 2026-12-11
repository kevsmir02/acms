<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cogs_control_number_request_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pma_remittance_filing_id')
                ->constrained('pma_remittance_filings')
                ->restrictOnDelete();
            $table->string('request_reference', 128);
            $table->string('request_reference_normalized', 128);
            $table->string('relationship_evidence_source', 255);
            $table->string('relationship_evidence_basis', 2000);
            $table->string('external_custody_reference', 500)->nullable();
            $table->boolean('relationship_confirmed')->default(true);
            $table->foreignId('linked_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('linked_at');
            $table->string('idempotency_key', 128)->nullable();
            $table->char('link_fingerprint', 64);
            $table->timestampsTz();

            $table->unique('request_reference_normalized', 'cogs_request_links_reference_normalized_unique');
            $table->index(['pma_remittance_filing_id', 'linked_at', 'id'], 'cogs_request_links_filing_linked_at_id_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_control_number_request_links
            ADD CONSTRAINT cogs_request_links_request_reference_non_blank_check
            CHECK (BTRIM(request_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_control_number_request_links
            ADD CONSTRAINT cogs_request_links_request_reference_normalized_non_blank_check
            CHECK (BTRIM(request_reference_normalized) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_control_number_request_links
            ADD CONSTRAINT cogs_request_links_evidence_source_non_blank_check
            CHECK (BTRIM(relationship_evidence_source) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_control_number_request_links
            ADD CONSTRAINT cogs_request_links_evidence_basis_non_blank_check
            CHECK (BTRIM(relationship_evidence_basis) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_control_number_request_links
            ADD CONSTRAINT cogs_request_links_external_custody_reference_non_blank_check
            CHECK (external_custody_reference IS NULL OR BTRIM(external_custody_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_control_number_request_links
            ADD CONSTRAINT cogs_request_links_relationship_confirmed_true_check
            CHECK (relationship_confirmed = true)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_control_number_request_links
            ADD CONSTRAINT cogs_request_links_idempotency_key_non_blank_check
            CHECK (idempotency_key IS NULL OR BTRIM(idempotency_key) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_control_number_request_links
            ADD CONSTRAINT cogs_request_links_link_fingerprint_length_check
            CHECK (CHAR_LENGTH(link_fingerprint) = 64)
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX cogs_request_links_idempotency_key_unique
            ON cogs_control_number_request_links (idempotency_key)
            WHERE idempotency_key IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('cogs_control_number_request_links');
    }
};
