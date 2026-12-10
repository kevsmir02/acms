<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('confirmed_payment_id')
                ->constrained('confirmed_payments')
                ->restrictOnDelete();
            $table->foreignId('obligation_id')
                ->constrained('obligations')
                ->restrictOnDelete();
            $table->decimal('allocated_amount', 12, 2);
            $table->timestampsTz();

            $table->unique('obligation_id', 'payment_allocations_obligation_id_unique');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE payment_allocations
            ADD CONSTRAINT payment_allocations_allocated_amount_positive_check
            CHECK (allocated_amount > 0)
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX payment_allocations_confirmed_payment_idx
            ON payment_allocations (confirmed_payment_id, id ASC)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_allocations');
    }
};
