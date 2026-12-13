<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('election_candidates', function (Blueprint $table): void {
            $table->text('biography')->nullable()->after('candidate_code');
            $table->string('photo_disk', 64)->nullable()->after('biography');
            $table->string('photo_storage_key', 255)->nullable()->after('photo_disk');
            $table->string('photo_original_filename', 255)->nullable()->after('photo_storage_key');
            $table->string('photo_mime_type', 128)->nullable()->after('photo_original_filename');
            $table->unsignedBigInteger('photo_size_bytes')->nullable()->after('photo_mime_type');
            $table->char('photo_sha256', 64)->nullable()->after('photo_size_bytes');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE election_candidates
            ADD CONSTRAINT election_candidates_photo_metadata_all_or_nothing_check
            CHECK (
                (
                    photo_disk IS NULL
                    AND photo_storage_key IS NULL
                    AND photo_mime_type IS NULL
                    AND photo_size_bytes IS NULL
                    AND photo_sha256 IS NULL
                )
                OR (
                    photo_disk IS NOT NULL
                    AND BTRIM(photo_disk) <> ''
                    AND photo_storage_key IS NOT NULL
                    AND BTRIM(photo_storage_key) <> ''
                    AND photo_mime_type IS NOT NULL
                    AND BTRIM(photo_mime_type) <> ''
                    AND photo_size_bytes IS NOT NULL
                    AND photo_size_bytes > 0
                    AND photo_sha256 IS NOT NULL
                    AND photo_sha256 ~ '^[0-9a-f]{64}$'
                )
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE election_candidates DROP CONSTRAINT IF EXISTS election_candidates_photo_metadata_all_or_nothing_check');

        Schema::table('election_candidates', function (Blueprint $table): void {
            $table->dropColumn([
                'biography',
                'photo_disk',
                'photo_storage_key',
                'photo_original_filename',
                'photo_mime_type',
                'photo_size_bytes',
                'photo_sha256',
            ]);
        });
    }
};
