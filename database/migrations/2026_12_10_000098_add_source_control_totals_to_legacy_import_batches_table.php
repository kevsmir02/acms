<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legacy_import_batches', function (Blueprint $table): void {
            $table->jsonb('source_control_totals')
                ->default(DB::raw("'[]'::jsonb"))
                ->after('source_collection_counts');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_import_batches
            ADD CONSTRAINT legacy_import_batches_source_control_totals_array_check
            CHECK (jsonb_typeof(source_control_totals) = 'array')
        SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE legacy_import_batches
            DROP CONSTRAINT IF EXISTS legacy_import_batches_source_control_totals_array_check
        SQL);

        Schema::table('legacy_import_batches', function (Blueprint $table): void {
            $table->dropColumn('source_control_totals');
        });
    }
};
