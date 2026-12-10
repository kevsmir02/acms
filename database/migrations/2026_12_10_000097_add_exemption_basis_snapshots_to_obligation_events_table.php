<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('obligation_events', function (Blueprint $table): void {
            $table->jsonb('before_exemption_basis')->nullable()->after('after_component_breakdown');
            $table->jsonb('after_exemption_basis')->nullable()->after('before_exemption_basis');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE obligation_events
            ADD CONSTRAINT obligation_events_exemption_basis_types_check
            CHECK (
                (before_exemption_basis IS NULL OR jsonb_typeof(before_exemption_basis) = 'object')
                AND (after_exemption_basis IS NULL OR jsonb_typeof(after_exemption_basis) = 'object')
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE obligation_events
            DROP CONSTRAINT IF EXISTS obligation_events_exemption_basis_types_check
        SQL);

        Schema::table('obligation_events', function (Blueprint $table): void {
            $table->dropColumn(['before_exemption_basis', 'after_exemption_basis']);
        });
    }
};
