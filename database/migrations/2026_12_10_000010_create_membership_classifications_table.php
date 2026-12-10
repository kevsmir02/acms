<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_classifications', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 128);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE membership_classifications
            ADD CONSTRAINT membership_classifications_name_not_blank_check
            CHECK (BTRIM(name) <> '')
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX membership_classifications_name_ci_unique
            ON membership_classifications (LOWER(BTRIM(name)))
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX membership_classifications_active_default_unique
            ON membership_classifications (is_default)
            WHERE is_default = true AND is_active = true
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX membership_classifications_catalogue_order_idx
            ON membership_classifications (is_default DESC, is_active DESC, LOWER(BTRIM(name)), id)
        SQL);

        $now = now()->utc();

        DB::table('membership_classifications')->insert([
            'name' => 'Regular Member',
            'description' => 'Default membership classification for newly enrolled members.',
            'is_active' => true,
            'is_default' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_classifications');
    }
};
