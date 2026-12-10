<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('balance_definitions', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 160);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('deactivated_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE balance_definitions
            ADD CONSTRAINT balance_definitions_title_not_blank_check
            CHECK (BTRIM(title) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE balance_definitions
            ADD CONSTRAINT balance_definitions_active_deactivated_at_check
            CHECK (
                (is_active = true AND deactivated_at IS NULL)
                OR (is_active = false AND deactivated_at IS NOT NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX balance_definitions_title_ci_unique
            ON balance_definitions (LOWER(BTRIM(title)))
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX balance_definitions_catalogue_order_idx
            ON balance_definitions (is_active DESC, LOWER(BTRIM(title)), id)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('balance_definitions');
    }
};
