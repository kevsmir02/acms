<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pma_remittance_filings', function (Blueprint $table): void {
            $table->string('filing_kind', 32)->default('original');
            $table->foreignId('amends_filing_id')
                ->nullable()
                ->constrained('pma_remittance_filings')
                ->restrictOnDelete();
            $table->string('adjustment_reason', 2000)->nullable();
            $table->string('adjustment_authority_reference', 500)->nullable();

            $table->index(['amends_filing_id', 'recorded_at', 'id'], 'pma_remittance_filings_amends_filing_idx');
            $table->index(['filing_kind', 'recorded_at', 'id'], 'pma_remittance_filings_kind_recorded_at_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filings
            ADD CONSTRAINT pma_remittance_filings_filing_kind_check
            CHECK (filing_kind IN ('original', 'external_adjustment'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filings
            ADD CONSTRAINT pma_remittance_filings_not_self_amending_check
            CHECK (amends_filing_id IS NULL OR amends_filing_id <> id)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filings
            ADD CONSTRAINT pma_remittance_filings_adjustment_attribution_check
            CHECK (
                (
                    filing_kind = 'original'
                    AND amends_filing_id IS NULL
                    AND adjustment_reason IS NULL
                    AND adjustment_authority_reference IS NULL
                )
                OR (
                    filing_kind = 'external_adjustment'
                    AND amends_filing_id IS NOT NULL
                    AND adjustment_reason IS NOT NULL AND BTRIM(adjustment_reason) <> ''
                    AND adjustment_authority_reference IS NOT NULL AND BTRIM(adjustment_authority_reference) <> ''
                )
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE pma_remittance_filings DROP CONSTRAINT IF EXISTS pma_remittance_filings_adjustment_attribution_check');
        DB::statement('ALTER TABLE pma_remittance_filings DROP CONSTRAINT IF EXISTS pma_remittance_filings_not_self_amending_check');
        DB::statement('ALTER TABLE pma_remittance_filings DROP CONSTRAINT IF EXISTS pma_remittance_filings_filing_kind_check');

        Schema::table('pma_remittance_filings', function (Blueprint $table): void {
            $table->dropIndex('pma_remittance_filings_kind_recorded_at_idx');
            $table->dropIndex('pma_remittance_filings_amends_filing_idx');
            $table->dropConstrainedForeignId('amends_filing_id');
            $table->dropColumn([
                'filing_kind',
                'adjustment_reason',
                'adjustment_authority_reference',
            ]);
        });
    }
};
