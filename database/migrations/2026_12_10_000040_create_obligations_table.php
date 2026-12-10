<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('obligations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_id')
                ->constrained('members')
                ->restrictOnDelete();
            $table->string('obligation_kind', 32);
            $table->foreignId('fiscal_year_id')
                ->nullable()
                ->constrained('fiscal_years')
                ->restrictOnDelete();
            $table->foreignId('fee_schedule_id')
                ->nullable()
                ->constrained('fee_schedules')
                ->restrictOnDelete();
            $table->foreignId('balance_definition_id')
                ->nullable()
                ->constrained('balance_definitions')
                ->restrictOnDelete();
            $table->foreignId('assigned_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->decimal('original_amount_owed', 12, 2);
            $table->jsonb('original_component_breakdown')->nullable();
            $table->jsonb('original_exemption_basis')->nullable();
            $table->jsonb('original_schedule_snapshot')->nullable();
            $table->jsonb('original_member_classification_snapshot')->nullable();

            $table->decimal('amount_owed', 12, 2);
            $table->jsonb('component_breakdown')->nullable();
            $table->jsonb('exemption_basis')->nullable();
            $table->string('status', 16)->default('active');
            $table->timestampTz('voided_at')->nullable();
            $table->boolean('needs_review')->default(false);
            $table->timestampTz('review_flagged_at')->nullable();
            $table->string('review_flag_reason', 500)->nullable();

            $table->timestampTz('assigned_at')->nullable();
            $table->boolean('assigned_date_unknown')->default(false);
            $table->string('covered_period_label', 128)->nullable();
            $table->string('provenance_source', 32)->nullable();
            $table->string('provenance_notes', 1000)->nullable();

            $table->string('legacy_source_dataset', 128)->nullable();
            $table->string('legacy_source_collection', 128)->nullable();
            $table->string('legacy_source_record_ref', 128)->nullable();

            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE obligations
            ADD CONSTRAINT obligations_kind_check
            CHECK (obligation_kind IN ('annual_dues', 'new_member', 'special_assessment', 'historical_balance'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE obligations
            ADD CONSTRAINT obligations_amounts_non_negative_check
            CHECK (original_amount_owed >= 0 AND amount_owed >= 0)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE obligations
            ADD CONSTRAINT obligations_status_check
            CHECK (status IN ('active', 'voided'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE obligations
            ADD CONSTRAINT obligations_status_voided_at_check
            CHECK (
                (status = 'active' AND voided_at IS NULL)
                OR (status = 'voided' AND voided_at IS NOT NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE obligations
            ADD CONSTRAINT obligations_review_flag_state_check
            CHECK (
                (needs_review = true AND review_flagged_at IS NOT NULL)
                OR (needs_review = false AND review_flagged_at IS NULL AND review_flag_reason IS NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE obligations
            ADD CONSTRAINT obligations_assigned_at_unknown_exclusivity_check
            CHECK (
                (assigned_at IS NOT NULL AND assigned_date_unknown = false)
                OR (assigned_at IS NULL AND assigned_date_unknown = true)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE obligations
            ADD CONSTRAINT obligations_provenance_source_check
            CHECK (
                provenance_source IS NULL
                OR provenance_source IN ('paper_record', 'legacy_current', 'legacy_archive')
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE obligations
            ADD CONSTRAINT obligations_historical_balance_fields_check
            CHECK (
                (
                    obligation_kind = 'historical_balance'
                    AND fee_schedule_id IS NULL
                    AND provenance_source IS NOT NULL
                    AND covered_period_label IS NOT NULL
                    AND BTRIM(covered_period_label) <> ''
                )
                OR (
                    obligation_kind <> 'historical_balance'
                    AND balance_definition_id IS NULL
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE obligations
            ADD CONSTRAINT obligations_jsonb_types_check
            CHECK (
                (original_component_breakdown IS NULL OR jsonb_typeof(original_component_breakdown) = 'array')
                AND (component_breakdown IS NULL OR jsonb_typeof(component_breakdown) = 'array')
                AND (original_exemption_basis IS NULL OR jsonb_typeof(original_exemption_basis) = 'object')
                AND (exemption_basis IS NULL OR jsonb_typeof(exemption_basis) = 'object')
                AND (original_schedule_snapshot IS NULL OR jsonb_typeof(original_schedule_snapshot) = 'object')
                AND (original_member_classification_snapshot IS NULL OR jsonb_typeof(original_member_classification_snapshot) = 'object')
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE obligations
            ADD CONSTRAINT obligations_legacy_source_triple_check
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
            CREATE UNIQUE INDEX obligations_active_member_schedule_fy_unique
            ON obligations (member_id, fee_schedule_id, fiscal_year_id)
            WHERE status = 'active' AND fee_schedule_id IS NOT NULL AND fiscal_year_id IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX obligations_active_member_schedule_no_fy_unique
            ON obligations (member_id, fee_schedule_id)
            WHERE status = 'active' AND fee_schedule_id IS NOT NULL AND fiscal_year_id IS NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX obligations_legacy_source_unique
            ON obligations (legacy_source_dataset, legacy_source_collection, legacy_source_record_ref)
            WHERE legacy_source_dataset IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX obligations_member_status_assigned_idx
            ON obligations (member_id, status, assigned_at DESC, id DESC)
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX obligations_needs_review_idx
            ON obligations (needs_review, status, id)
            WHERE needs_review = true
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX obligations_fee_schedule_idx
            ON obligations (fee_schedule_id)
            WHERE fee_schedule_id IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX obligations_balance_definition_idx
            ON obligations (balance_definition_id)
            WHERE balance_definition_id IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('obligations');
    }
};
