<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_schedules', function (Blueprint $table): void {
            $table->string('target_designation', 32)
                ->nullable()
                ->after('membership_classification_id');
            $table->date('effective_from')
                ->nullable()
                ->after('exemption_metadata');
            $table->date('effective_until')
                ->nullable()
                ->after('effective_from');
            $table->string('evidence_reference', 255)
                ->nullable()
                ->after('effective_until');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE fee_schedules
            ADD CONSTRAINT fee_schedules_target_designation_check
            CHECK (
                target_designation IS NULL
                OR target_designation IN ('Past President')
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE fee_schedules
            ADD CONSTRAINT fee_schedules_effective_window_check
            CHECK (
                effective_from IS NULL
                OR effective_until IS NULL
                OR effective_until >= effective_from
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE fee_schedules
            ADD CONSTRAINT fee_schedules_evidence_reference_not_blank_check
            CHECK (
                evidence_reference IS NULL
                OR BTRIM(evidence_reference) <> ''
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE fee_schedules DROP CONSTRAINT IF EXISTS fee_schedules_evidence_reference_not_blank_check');
        DB::statement('ALTER TABLE fee_schedules DROP CONSTRAINT IF EXISTS fee_schedules_effective_window_check');
        DB::statement('ALTER TABLE fee_schedules DROP CONSTRAINT IF EXISTS fee_schedules_target_designation_check');

        Schema::table('fee_schedules', function (Blueprint $table): void {
            $table->dropColumn([
                'target_designation',
                'effective_from',
                'effective_until',
                'evidence_reference',
            ]);
        });
    }
};
