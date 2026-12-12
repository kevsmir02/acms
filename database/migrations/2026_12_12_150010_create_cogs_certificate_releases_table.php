<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cogs_certificate_releases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cogs_certificate_id')
                ->constrained('cogs_certificates')
                ->restrictOnDelete();
            $table->string('release_status', 32)->default('released');
            $table->foreignId('released_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('released_at');
            $table->date('release_date_local');
            $table->boolean('released_with_issuance')->default(false);
            $table->string('release_reason', 500);
            $table->string('release_authority_reference', 255)->nullable();
            $table->foreignId('prc_licence_verification_id')
                ->constrained('prc_licence_verifications')
                ->restrictOnDelete();
            $table->jsonb('release_eligibility_snapshot');
            $table->string('idempotency_key', 128)->nullable();
            $table->timestampsTz();

            $table->unique('cogs_certificate_id', 'cogs_certificate_releases_certificate_unique');
            $table->index(['released_at', 'id'], 'cogs_certificate_releases_released_at_id_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificate_releases
            ADD CONSTRAINT cogs_certificate_releases_status_check
            CHECK (release_status IN ('released'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificate_releases
            ADD CONSTRAINT cogs_certificate_releases_reason_non_blank_check
            CHECK (BTRIM(release_reason) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificate_releases
            ADD CONSTRAINT cogs_certificate_releases_authority_ref_non_blank_check
            CHECK (release_authority_reference IS NULL OR BTRIM(release_authority_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificate_releases
            ADD CONSTRAINT cogs_certificate_releases_eligibility_object_check
            CHECK (jsonb_typeof(release_eligibility_snapshot) = 'object')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_certificate_releases
            ADD CONSTRAINT cogs_certificate_releases_idempotency_key_non_blank_check
            CHECK (idempotency_key IS NULL OR BTRIM(idempotency_key) <> '')
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX cogs_certificate_releases_idempotency_key_unique
            ON cogs_certificate_releases (idempotency_key)
            WHERE idempotency_key IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('cogs_certificate_releases');
    }
};
