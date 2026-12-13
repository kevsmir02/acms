<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_classifications', function (Blueprint $table): void {
            $table->string('legacy_source_dataset', 128)->nullable()->after('is_default');
            $table->string('legacy_source_collection', 64)->nullable()->after('legacy_source_dataset');
            $table->string('legacy_source_record_ref', 128)->nullable()->after('legacy_source_collection');
            $table->string('legacy_source_created_at', 64)->nullable()->after('legacy_source_record_ref');
            $table->string('legacy_source_updated_at', 64)->nullable()->after('legacy_source_created_at');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE membership_classifications
            ADD CONSTRAINT membership_classifications_legacy_provenance_all_or_nothing_check
            CHECK (
                (
                    legacy_source_dataset IS NULL
                    AND legacy_source_collection IS NULL
                    AND legacy_source_record_ref IS NULL
                )
                OR (
                    legacy_source_dataset IS NOT NULL
                    AND BTRIM(legacy_source_dataset) <> ''
                    AND legacy_source_collection IS NOT NULL
                    AND BTRIM(legacy_source_collection) <> ''
                    AND legacy_source_record_ref IS NOT NULL
                    AND BTRIM(legacy_source_record_ref) <> ''
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX membership_classifications_legacy_source_unique
            ON membership_classifications (legacy_source_dataset, legacy_source_collection, legacy_source_record_ref)
            WHERE legacy_source_dataset IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS membership_classifications_legacy_source_unique');
        DB::statement('ALTER TABLE membership_classifications DROP CONSTRAINT IF EXISTS membership_classifications_legacy_provenance_all_or_nothing_check');

        Schema::table('membership_classifications', function (Blueprint $table): void {
            $table->dropColumn([
                'legacy_source_dataset',
                'legacy_source_collection',
                'legacy_source_record_ref',
                'legacy_source_created_at',
                'legacy_source_updated_at',
            ]);
        });
    }
};
