<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_identity_candidates', function (Blueprint $table): void {
            $table->id();
            $table->string('legacy_source_dataset', 128);
            $table->string('legacy_source_collection', 128);
            $table->string('legacy_source_record_ref', 128);
            $table->string('first_name', 128);
            $table->string('middle_name', 128)->nullable();
            $table->string('last_name', 128);
            $table->string('pma_number', 64)->nullable();
            $table->string('prc_number', 64)->nullable();
            $table->string('recorded_classification', 128)->nullable();
            $table->foreignId('resolved_member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(
                ['legacy_source_dataset', 'legacy_source_collection', 'legacy_source_record_ref'],
                'legacy_candidates_source_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_identity_candidates');
    }
};
