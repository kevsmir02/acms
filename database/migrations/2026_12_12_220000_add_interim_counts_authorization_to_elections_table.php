<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('elections', function (Blueprint $table): void {
            $table->boolean('interim_counts_authorized')->default(false);
            $table->string('interim_counts_authority_reference', 120)->nullable();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE elections
            ADD CONSTRAINT elections_interim_counts_authority_reference_check
            CHECK (
                NOT interim_counts_authorized
                OR (
                    interim_counts_authority_reference IS NOT NULL
                    AND BTRIM(interim_counts_authority_reference) <> ''
                )
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE elections DROP CONSTRAINT IF EXISTS elections_interim_counts_authority_reference_check');

        Schema::table('elections', function (Blueprint $table): void {
            $table->dropColumn([
                'interim_counts_authorized',
                'interim_counts_authority_reference',
            ]);
        });
    }
};
