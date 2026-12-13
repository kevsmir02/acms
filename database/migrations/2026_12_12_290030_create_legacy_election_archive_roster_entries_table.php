<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_election_archive_roster_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('election_archive_id')
                ->constrained('legacy_election_archives')
                ->cascadeOnDelete();
            $table->string('legacy_roster_id', 128);
            $table->string('legacy_member_ref', 128)->nullable();
            $table->string('historical_standing_label', 120)->nullable();
            $table->boolean('participated_flag')->nullable();
            $table->char('entry_fingerprint', 64);
            $table->jsonb('preserved_metadata');
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_election_archive_roster_entries
            ADD CONSTRAINT legacy_election_archive_roster_entries_check
            CHECK (
                BTRIM(legacy_roster_id) <> ''
                AND entry_fingerprint ~ '^[0-9a-f]{64}$'
                AND jsonb_typeof(preserved_metadata) = 'object'
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX legacy_election_archive_roster_entries_archive_legacy_id_unique
            ON legacy_election_archive_roster_entries (election_archive_id, legacy_roster_id)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_election_archive_roster_entries');
    }
};
