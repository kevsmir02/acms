<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_submission_obligations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_submission_id')
                ->constrained('payment_submissions')
                ->restrictOnDelete();
            $table->foreignId('obligation_id')
                ->constrained('obligations')
                ->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['payment_submission_id', 'obligation_id'], 'payment_submission_obligations_unique');
        });

        DB::statement(<<<'SQL'
            CREATE INDEX payment_submission_obligations_obligation_idx
            ON payment_submission_obligations (obligation_id, payment_submission_id)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_submission_obligations');
    }
};
