<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pma_remittance_filing_coverage_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pma_remittance_filing_coverage_id')
                ->constrained('pma_remittance_filing_coverages')
                ->restrictOnDelete();
            $table->foreignId('confirmed_payment_transfer_id')
                ->constrained('confirmed_payment_transfers')
                ->restrictOnDelete();
            $table->foreignId('payment_submission_id')
                ->constrained('payment_submissions')
                ->restrictOnDelete();
            $table->foreignId('payment_review_attempt_id')
                ->constrained('payment_review_attempts')
                ->restrictOnDelete();
            $table->decimal('transfer_amount', 12, 2);
            $table->decimal('allocated_to_obligation_amount', 12, 2);
            $table->date('transfer_date')->nullable();
            $table->char('proof_sha256', 64)->nullable();
            $table->timestampsTz();

            $table->unique(
                ['pma_remittance_filing_coverage_id', 'confirmed_payment_transfer_id'],
                'pma_coverage_transfers_coverage_transfer_unique',
            );
            $table->index(['confirmed_payment_transfer_id'], 'pma_coverage_transfers_transfer_id_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filing_coverage_transfers
            ADD CONSTRAINT pma_coverage_transfers_amounts_check
            CHECK (
                transfer_amount > 0
                AND allocated_to_obligation_amount > 0
                AND allocated_to_obligation_amount <= transfer_amount
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filing_coverage_transfers
            ADD CONSTRAINT pma_coverage_transfers_proof_sha256_check
            CHECK (proof_sha256 IS NULL OR CHAR_LENGTH(proof_sha256) = 64)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('pma_remittance_filing_coverage_transfers');
    }
};
