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
            $table->boolean('is_synthetic_rehearsal')->default(false);
            $table->unsignedSmallInteger('ballot_max_selections')->default(15);
            $table->unsignedSmallInteger('ballot_min_selections')->default(1);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE elections
            ADD CONSTRAINT elections_ballot_max_selections_range_check
            CHECK (ballot_max_selections >= 1 AND ballot_max_selections <= 100)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE elections
            ADD CONSTRAINT elections_ballot_min_selections_range_check
            CHECK (ballot_min_selections >= 0 AND ballot_min_selections <= ballot_max_selections)
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE elections DROP CONSTRAINT IF EXISTS elections_ballot_min_selections_range_check');
        DB::statement('ALTER TABLE elections DROP CONSTRAINT IF EXISTS elections_ballot_max_selections_range_check');

        Schema::table('elections', function (Blueprint $table): void {
            $table->dropColumn([
                'is_synthetic_rehearsal',
                'ballot_max_selections',
                'ballot_min_selections',
            ]);
        });
    }
};
