<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paid_allocation_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('confirmed_payment_id')
                ->constrained('confirmed_payments')
                ->restrictOnDelete();
            $table->foreignId('actor_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('correction_disposition', 64);
            $table->string('correction_scope', 64);
            $table->string('external_authority_reference', 255);
            $table->string('reason', 1000);
            $table->date('effective_date_local');
            $table->timestampTz('occurred_at');
            $table->unsignedInteger('expected_allocation_version');
            $table->unsignedInteger('resulting_allocation_version');
            $table->jsonb('before_allocations_snapshot');
            $table->jsonb('after_allocations_snapshot');
            $table->decimal('before_allocated_total', 12, 2);
            $table->decimal('after_allocated_total', 12, 2);
            $table->string('idempotency_key', 128)->nullable();

            $table->unique(
                ['confirmed_payment_id', 'resulting_allocation_version'],
                'paid_allocation_corrections_payment_version_unique',
            );
            $table->index(
                ['confirmed_payment_id', 'occurred_at', 'id'],
                'paid_allocation_corrections_payment_occurred_idx',
            );
        });

        DB::statement(<<<'SQL'
            ALTER TABLE paid_allocation_corrections
            ADD CONSTRAINT paid_allocation_corrections_disposition_check
            CHECK (correction_disposition IN ('reallocate_wrong_year_obligation'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE paid_allocation_corrections
            ADD CONSTRAINT paid_allocation_corrections_scope_check
            CHECK (correction_scope IN ('member_allocation_error', 'pma_remittance_adjustment'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE paid_allocation_corrections
            ADD CONSTRAINT paid_allocation_corrections_authority_not_blank_check
            CHECK (BTRIM(external_authority_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE paid_allocation_corrections
            ADD CONSTRAINT paid_allocation_corrections_reason_not_blank_check
            CHECK (BTRIM(reason) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE paid_allocation_corrections
            ADD CONSTRAINT paid_allocation_corrections_version_progression_check
            CHECK (
                expected_allocation_version >= 1
                AND resulting_allocation_version = expected_allocation_version + 1
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE paid_allocation_corrections
            ADD CONSTRAINT paid_allocation_corrections_snapshots_non_empty_array_check
            CHECK (
                jsonb_typeof(before_allocations_snapshot) = 'array'
                AND jsonb_array_length(before_allocations_snapshot) > 0
                AND jsonb_typeof(after_allocations_snapshot) = 'array'
                AND jsonb_array_length(after_allocations_snapshot) > 0
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE paid_allocation_corrections
            ADD CONSTRAINT paid_allocation_corrections_totals_exact_check
            CHECK (
                before_allocated_total > 0
                AND after_allocated_total > 0
                AND after_allocated_total = before_allocated_total
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE paid_allocation_corrections
            ADD CONSTRAINT paid_allocation_corrections_idempotency_key_not_blank_check
            CHECK (idempotency_key IS NULL OR BTRIM(idempotency_key) <> '')
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX paid_allocation_corrections_idempotency_unique
            ON paid_allocation_corrections (confirmed_payment_id, idempotency_key)
            WHERE idempotency_key IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('paid_allocation_corrections');
    }
};
