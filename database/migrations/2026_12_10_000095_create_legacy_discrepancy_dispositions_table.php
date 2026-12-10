<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_discrepancy_dispositions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('discrepancy_id')
                ->constrained('legacy_reconciliation_discrepancies')
                ->restrictOnDelete();
            $table->foreignId('actor_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('occurred_at');
            $table->string('previous_classification', 32);
            $table->string('new_classification', 32);
            $table->string('previous_status', 32);
            $table->string('new_status', 32);
            $table->string('rationale', 2000);
            $table->string('external_authority_reference', 255)->nullable();

            $table->index(
                ['discrepancy_id', 'occurred_at', 'id'],
                'legacy_discrepancy_dispositions_discrepancy_occurred_idx',
            );
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_discrepancy_dispositions
            ADD CONSTRAINT legacy_discrepancy_dispositions_prev_classification_check
            CHECK (previous_classification IN ('unclassified', 'source_gap', 'conversion_defect'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_discrepancy_dispositions
            ADD CONSTRAINT legacy_discrepancy_dispositions_new_classification_check
            CHECK (new_classification IN ('source_gap', 'conversion_defect'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_discrepancy_dispositions
            ADD CONSTRAINT legacy_discrepancy_dispositions_status_check
            CHECK (
                previous_status IN ('open', 'accepted_source_gap', 'requires_external_adjudication', 'resolved')
                AND new_status IN ('open', 'accepted_source_gap', 'requires_external_adjudication', 'resolved')
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_discrepancy_dispositions
            ADD CONSTRAINT legacy_discrepancy_dispositions_q25_classification_check
            CHECK (
                NOT (
                    new_classification = 'conversion_defect'
                    AND new_status = 'accepted_source_gap'
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_discrepancy_dispositions
            ADD CONSTRAINT legacy_discrepancy_dispositions_rationale_not_blank_check
            CHECK (BTRIM(rationale) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_discrepancy_dispositions
            ADD CONSTRAINT legacy_discrepancy_dispositions_authority_ref_not_blank_check
            CHECK (external_authority_reference IS NULL OR BTRIM(external_authority_reference) <> '')
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_discrepancy_dispositions');
    }
};
