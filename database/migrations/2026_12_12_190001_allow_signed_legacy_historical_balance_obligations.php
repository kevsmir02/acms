<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE obligations
            DROP CONSTRAINT IF EXISTS obligations_amounts_non_negative_check
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE obligations
            ADD CONSTRAINT obligations_amounts_non_negative_check
            CHECK (
                (original_amount_owed >= 0 AND amount_owed >= 0)
                OR (
                    obligation_kind = 'historical_balance'
                    AND legacy_source_dataset IS NOT NULL
                    AND legacy_source_collection IS NOT NULL
                    AND legacy_source_record_ref IS NOT NULL
                    AND original_amount_owed < 0
                    AND amount_owed = original_amount_owed
                )
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE obligations
            DROP CONSTRAINT IF EXISTS obligations_amounts_non_negative_check
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE obligations
            ADD CONSTRAINT obligations_amounts_non_negative_check
            CHECK (original_amount_owed >= 0 AND amount_owed >= 0)
        SQL);
    }
};
