<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('members', function (Blueprint $table): void {
            $table->id();
            $table->string('first_name', 128);
            $table->string('middle_name', 128)->nullable();
            $table->string('last_name', 128);
            $table->string('pma_number', 64)->nullable();
            $table->string('prc_number', 64)->nullable();
            $table->string('contact_email', 255)->nullable();
            $table->string('phone', 64)->nullable();
            $table->string('mailing_address', 500)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('field_of_practice', 128)->nullable();
            $table->date('licence_expiry_date')->nullable();
            $table->string('membership_classification', 128)->default('Regular Member');
            $table->string('historical_classification', 128)->nullable();
            $table->jsonb('designations')->default(DB::raw("'[]'::jsonb"));
            $table->string('legacy_source_dataset', 128)->nullable();
            $table->string('legacy_source_collection', 128)->nullable();
            $table->string('legacy_source_record_ref', 128)->nullable();
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE members
            ADD CONSTRAINT members_legacy_source_triple_check
            CHECK (
                (
                    legacy_source_dataset IS NULL
                    AND legacy_source_collection IS NULL
                    AND legacy_source_record_ref IS NULL
                )
                OR (
                    legacy_source_dataset IS NOT NULL
                    AND legacy_source_collection IS NOT NULL
                    AND legacy_source_record_ref IS NOT NULL
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE members
            ADD CONSTRAINT members_designations_is_array_check
            CHECK (jsonb_typeof(designations) = 'array')
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX members_legacy_source_unique
            ON members (legacy_source_dataset, legacy_source_collection, legacy_source_record_ref)
            WHERE legacy_source_dataset IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX members_name_order_idx
            ON members (last_name, first_name, middle_name, id)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('members');
    }
};
