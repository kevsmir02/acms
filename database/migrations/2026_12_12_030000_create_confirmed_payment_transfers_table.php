<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('confirmed_payment_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('confirmed_payment_id')
                ->constrained('confirmed_payments')
                ->restrictOnDelete();
            $table->foreignId('payment_submission_id')
                ->constrained('payment_submissions')
                ->restrictOnDelete();
            $table->foreignId('payment_review_attempt_id')
                ->constrained('payment_review_attempts')
                ->restrictOnDelete();
            $table->decimal('transfer_amount', 12, 2);
            $table->date('transfer_date')->nullable();
            $table->char('proof_sha256', 64)->nullable();
            $table->timestampsTz();

            $table->unique('payment_submission_id', 'confirmed_payment_transfers_submission_unique');
            $table->unique('payment_review_attempt_id', 'confirmed_payment_transfers_attempt_unique');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE confirmed_payment_transfers
            ADD CONSTRAINT confirmed_payment_transfers_amount_positive_check
            CHECK (transfer_amount > 0)
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX confirmed_payment_transfers_payment_idx
            ON confirmed_payment_transfers (confirmed_payment_id, id ASC)
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX confirmed_payment_transfers_proof_sha256_idx
            ON confirmed_payment_transfers (proof_sha256)
            WHERE proof_sha256 IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('confirmed_payment_transfers');
    }
};
