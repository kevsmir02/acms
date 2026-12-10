<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->foreignId('membership_classification_id')
                ->nullable()
                ->constrained('membership_classifications')
                ->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            INSERT INTO membership_classifications (name, description, is_active, is_default, created_at, updated_at)
            SELECT DISTINCT ON (LOWER(BTRIM(m.membership_classification)))
                BTRIM(m.membership_classification) AS name,
                NULL AS description,
                true AS is_active,
                false AS is_default,
                NOW() AT TIME ZONE 'UTC' AS created_at,
                NOW() AT TIME ZONE 'UTC' AS updated_at
            FROM members m
            WHERE m.membership_classification IS NOT NULL
                AND BTRIM(m.membership_classification) <> ''
                AND NOT EXISTS (
                    SELECT 1
                    FROM membership_classifications mc
                    WHERE LOWER(BTRIM(mc.name)) = LOWER(BTRIM(m.membership_classification))
                )
            ORDER BY LOWER(BTRIM(m.membership_classification)), m.id
        SQL);

        DB::statement(<<<'SQL'
            UPDATE members m
            SET membership_classification_id = mc.id,
                membership_classification = mc.name
            FROM membership_classifications mc
            WHERE LOWER(BTRIM(mc.name)) = LOWER(BTRIM(m.membership_classification))
        SQL);

        DB::statement(<<<'SQL'
            UPDATE members m
            SET membership_classification_id = mc.id,
                membership_classification = mc.name
            FROM membership_classifications mc
            WHERE m.membership_classification_id IS NULL
                AND mc.is_default = true
                AND mc.is_active = true
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE members
            ALTER COLUMN membership_classification_id SET NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX members_membership_classification_id_idx
            ON members (membership_classification_id)
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX members_pma_number_ci_idx
            ON members (LOWER(pma_number))
            WHERE pma_number IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX members_prc_number_ci_idx
            ON members (LOWER(prc_number))
            WHERE prc_number IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX members_designations_gin_idx
            ON members USING GIN (designations)
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS members_designations_gin_idx');
        DB::statement('DROP INDEX IF EXISTS members_prc_number_ci_idx');
        DB::statement('DROP INDEX IF EXISTS members_pma_number_ci_idx');
        DB::statement('DROP INDEX IF EXISTS members_membership_classification_id_idx');

        Schema::table('members', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('membership_classification_id');
        });
    }
};
