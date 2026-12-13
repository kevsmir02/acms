<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE legacy_conversion_runs
            DROP CONSTRAINT IF EXISTS legacy_conversion_runs_scope_check
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_conversion_runs
            ADD CONSTRAINT legacy_conversion_runs_scope_check
            CHECK (conversion_scope IN ('members', 'obligations', 'payments', 'media', 'election_archives'))
        SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE legacy_conversion_runs
            DROP CONSTRAINT IF EXISTS legacy_conversion_runs_scope_check
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_conversion_runs
            ADD CONSTRAINT legacy_conversion_runs_scope_check
            CHECK (conversion_scope IN ('members', 'obligations', 'payments', 'media'))
        SQL);
    }
};
