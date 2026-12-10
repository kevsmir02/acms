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
            $table->jsonb('source_collection_counts')
                ->default(DB::raw("'{}'::jsonb"))
                ->after('converted_record_count');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_import_batches
            ADD CONSTRAINT legacy_import_batches_source_collection_counts_object_check
            CHECK (jsonb_typeof(source_collection_counts) = 'object')
        SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE legacy_import_batches
            DROP CONSTRAINT IF EXISTS legacy_import_batches_source_collection_counts_object_check
        SQL);

        Schema::table('legacy_import_batches', function (Blueprint $table): void {
            $table->dropColumn('source_collection_counts');
        });
    }
};
