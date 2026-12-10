<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiscal_years', function (Blueprint $table): void {
            $table->id();
            $table->string('label', 64);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE fiscal_years
            ADD CONSTRAINT fiscal_years_label_not_blank_check
            CHECK (BTRIM(label) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE fiscal_years
            ADD CONSTRAINT fiscal_years_starts_on_june_first_check
            CHECK (EXTRACT(MONTH FROM starts_on) = 6 AND EXTRACT(DAY FROM starts_on) = 1)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE fiscal_years
            ADD CONSTRAINT fiscal_years_ends_on_may_thirty_first_next_year_check
            CHECK (
                EXTRACT(MONTH FROM ends_on) = 5
                AND EXTRACT(DAY FROM ends_on) = 31
                AND EXTRACT(YEAR FROM ends_on) = EXTRACT(YEAR FROM starts_on) + 1
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX fiscal_years_label_ci_unique
            ON fiscal_years (LOWER(BTRIM(label)))
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX fiscal_years_starts_on_unique
            ON fiscal_years (starts_on)
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX fiscal_years_ends_on_unique
            ON fiscal_years (ends_on)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_years');
    }
};
