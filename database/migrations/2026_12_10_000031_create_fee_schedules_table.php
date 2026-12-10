<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_schedules', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 160);
            $table->string('description', 500)->nullable();
            $table->string('kind', 32);
            $table->foreignId('fiscal_year_id')
                ->nullable()
                ->constrained('fiscal_years')
                ->restrictOnDelete();
            $table->foreignId('membership_classification_id')
                ->nullable()
                ->constrained('membership_classifications')
                ->restrictOnDelete();
            $table->decimal('nominal_total', 12, 2);
            $table->jsonb('exemption_metadata')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('deactivated_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE fee_schedules
            ADD CONSTRAINT fee_schedules_name_not_blank_check
            CHECK (BTRIM(name) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE fee_schedules
            ADD CONSTRAINT fee_schedules_kind_check
            CHECK (kind IN ('annual_dues', 'new_member', 'special_assessment'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE fee_schedules
            ADD CONSTRAINT fee_schedules_nominal_total_non_negative_check
            CHECK (nominal_total >= 0)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE fee_schedules
            ADD CONSTRAINT fee_schedules_active_deactivated_at_check
            CHECK (
                (is_active = true AND deactivated_at IS NULL)
                OR (is_active = false AND deactivated_at IS NOT NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX fee_schedules_name_fiscal_year_ci_unique
            ON fee_schedules (LOWER(BTRIM(name)), COALESCE(fiscal_year_id, 0))
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX fee_schedules_catalogue_order_idx
            ON fee_schedules (is_active DESC, LOWER(BTRIM(name)), id)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_schedules');
    }
};
