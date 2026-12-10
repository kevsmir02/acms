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
            $table->string('standing', 32)->default('active')->after('designations');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE members
            ADD CONSTRAINT members_standing_check
            CHECK (standing IN ('active', 'inactive', 'resigned'))
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE members DROP CONSTRAINT IF EXISTS members_standing_check');

        Schema::table('members', function (Blueprint $table): void {
            $table->dropColumn('standing');
        });
    }
};
