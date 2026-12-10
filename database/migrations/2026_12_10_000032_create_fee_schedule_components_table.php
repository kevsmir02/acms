<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_schedule_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fee_schedule_id')
                ->constrained('fee_schedules')
                ->cascadeOnDelete();
            $table->string('component_type', 32);
            $table->string('label', 120);
            $table->decimal('amount', 12, 2);
            $table->boolean('is_exempt')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE fee_schedule_components
            ADD CONSTRAINT fee_schedule_components_type_check
            CHECK (component_type IN ('pma_dues', 'acms_dues', 'mutual_aid_dues', 'additional_fee'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE fee_schedule_components
            ADD CONSTRAINT fee_schedule_components_label_not_blank_check
            CHECK (BTRIM(label) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE fee_schedule_components
            ADD CONSTRAINT fee_schedule_components_amount_non_negative_check
            CHECK (amount >= 0)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE fee_schedule_components
            ADD CONSTRAINT fee_schedule_components_exempt_zero_amount_check
            CHECK (NOT is_exempt OR amount = 0.00)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE fee_schedule_components
            ADD CONSTRAINT fee_schedule_components_exempt_annual_dues_only_check
            CHECK (NOT is_exempt OR component_type IN ('pma_dues', 'acms_dues', 'mutual_aid_dues'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE fee_schedule_components
            ADD CONSTRAINT fee_schedule_components_sort_order_non_negative_check
            CHECK (sort_order >= 0)
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX fee_schedule_components_standard_type_unique
            ON fee_schedule_components (fee_schedule_id, component_type)
            WHERE component_type IN ('pma_dues', 'acms_dues', 'mutual_aid_dues')
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX fee_schedule_components_additional_label_ci_unique
            ON fee_schedule_components (fee_schedule_id, LOWER(BTRIM(label)))
            WHERE component_type = 'additional_fee'
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX fee_schedule_components_schedule_order_idx
            ON fee_schedule_components (fee_schedule_id, sort_order, id)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_schedule_components');
    }
};
