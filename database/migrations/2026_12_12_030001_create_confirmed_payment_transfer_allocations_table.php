<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('confirmed_payment_transfer_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('confirmed_payment_transfer_id')
                ->constrained('confirmed_payment_transfers')
                ->restrictOnDelete();
            $table->foreignId('obligation_id')
                ->constrained('obligations')
                ->restrictOnDelete();
            $table->decimal('allocated_amount', 12, 2);
            $table->timestampsTz();

            $table->unique(
                ['confirmed_payment_transfer_id', 'obligation_id'],
                'confirmed_payment_transfer_allocations_unique',
            );
        });

        DB::statement(<<<'SQL'
            ALTER TABLE confirmed_payment_transfer_allocations
            ADD CONSTRAINT confirmed_payment_transfer_allocations_amount_positive_check
            CHECK (allocated_amount > 0)
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX confirmed_payment_transfer_allocations_obligation_idx
            ON confirmed_payment_transfer_allocations (obligation_id, confirmed_payment_transfer_id)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('confirmed_payment_transfer_allocations');
    }
};
