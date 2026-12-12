<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('confirmed_payments', function (Blueprint $table): void {
            $table->unsignedInteger('allocation_version')->default(1);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE confirmed_payments
            ADD CONSTRAINT confirmed_payments_allocation_version_positive_check
            CHECK (allocation_version >= 1)
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE confirmed_payments DROP CONSTRAINT IF EXISTS confirmed_payments_allocation_version_positive_check');

        Schema::table('confirmed_payments', function (Blueprint $table): void {
            $table->dropColumn('allocation_version');
        });
    }
};
