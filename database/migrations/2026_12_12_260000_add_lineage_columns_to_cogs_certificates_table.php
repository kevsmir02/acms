<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cogs_certificates', function (Blueprint $table): void {
            $table->unsignedInteger('version_number')->default(1);
            $table->foreignId('replaces_certificate_id')
                ->nullable()
                ->constrained('cogs_certificates')
                ->restrictOnDelete();
            $table->foreignId('lineage_root_certificate_id')
                ->nullable()
                ->constrained('cogs_certificates')
                ->restrictOnDelete();

            $table->dropUnique('cogs_certificates_member_fiscal_year_unique');
            $table->unique(
                ['member_id', 'fiscal_year_id', 'version_number'],
                'cogs_certificates_member_fy_version_unique',
            );
            $table->index(
                ['lineage_root_certificate_id', 'version_number', 'id'],
                'cogs_certificates_lineage_root_version_idx',
            );
        });

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_version_number_positive_check
            CHECK (version_number >= 1)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_lineage_consistency_check
            CHECK (
                (version_number = 1 AND replaces_certificate_id IS NULL AND lineage_root_certificate_id IS NULL)
                OR
                (version_number > 1 AND replaces_certificate_id IS NOT NULL AND lineage_root_certificate_id IS NOT NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_no_self_replace_check
            CHECK (replaces_certificate_id IS NULL OR replaces_certificate_id <> id)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificates
            ADD CONSTRAINT cogs_certificates_no_self_root_check
            CHECK (lineage_root_certificate_id IS NULL OR lineage_root_certificate_id <> id)
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX cogs_certificates_replaces_certificate_unique
            ON cogs_certificates (replaces_certificate_id)
            WHERE replaces_certificate_id IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS cogs_certificates_replaces_certificate_unique');
        DB::statement('ALTER TABLE cogs_certificates DROP CONSTRAINT IF EXISTS cogs_certificates_no_self_root_check');
        DB::statement('ALTER TABLE cogs_certificates DROP CONSTRAINT IF EXISTS cogs_certificates_no_self_replace_check');
        DB::statement('ALTER TABLE cogs_certificates DROP CONSTRAINT IF EXISTS cogs_certificates_lineage_consistency_check');
        DB::statement('ALTER TABLE cogs_certificates DROP CONSTRAINT IF EXISTS cogs_certificates_version_number_positive_check');

        Schema::table('cogs_certificates', function (Blueprint $table): void {
            $table->dropIndex('cogs_certificates_lineage_root_version_idx');
            $table->dropUnique('cogs_certificates_member_fy_version_unique');
            $table->dropConstrainedForeignId('lineage_root_certificate_id');
            $table->dropConstrainedForeignId('replaces_certificate_id');
            $table->dropColumn('version_number');
            $table->unique(['member_id', 'fiscal_year_id'], 'cogs_certificates_member_fiscal_year_unique');
        });
    }
};
