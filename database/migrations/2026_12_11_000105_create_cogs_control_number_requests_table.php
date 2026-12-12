<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cogs_control_number_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('request_reference', 128);
            $table->string('request_reference_normalized', 128);
            $table->string('external_custody_reference', 500)->nullable();
            $table->foreignId('created_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampsTz();

            $table->unique('request_reference_normalized', 'cogs_requests_reference_normalized_unique');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_control_number_requests
            ADD CONSTRAINT cogs_requests_request_reference_non_blank_check
            CHECK (BTRIM(request_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_control_number_requests
            ADD CONSTRAINT cogs_requests_request_reference_normalized_non_blank_check
            CHECK (BTRIM(request_reference_normalized) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE cogs_control_number_requests
            ADD CONSTRAINT cogs_requests_external_custody_reference_non_blank_check
            CHECK (external_custody_reference IS NULL OR BTRIM(external_custody_reference) <> '')
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('cogs_control_number_requests');
    }
};
