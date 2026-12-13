<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('returned_control_numbers', function (Blueprint $table): void {
            $table->timestampTz('retired_at')->nullable()->after('encoded_at');
            $table->foreignId('retired_by_user_id')
                ->nullable()
                ->after('retired_at')
                ->constrained('users')
                ->restrictOnDelete();
            $table->text('retirement_reason')->nullable()->after('retired_by_user_id');
        });

        DB::statement('ALTER TABLE returned_control_numbers DROP CONSTRAINT IF EXISTS returned_controls_staging_status_and_holds_check');

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_staging_status_and_holds_check
            CHECK (
                (
                    staging_status = 'staged_for_review'
                    AND jsonb_typeof(hold_reasons) = 'array'
                    AND jsonb_array_length(hold_reasons) = 0
                    AND member_id IS NOT NULL
                    AND fiscal_year_id IS NOT NULL
                    AND is_compound_reference = false
                    AND remittance_linkage_mode <> 'unlinked_pending_evidence'
                    AND retired_at IS NULL
                    AND retired_by_user_id IS NULL
                    AND retirement_reason IS NULL
                )
                OR (
                    staging_status = 'held'
                    AND jsonb_typeof(hold_reasons) = 'array'
                    AND jsonb_array_length(hold_reasons) > 0
                    AND retired_at IS NULL
                    AND retired_by_user_id IS NULL
                    AND retirement_reason IS NULL
                )
                OR (
                    staging_status = 'retired'
                    AND retired_at IS NOT NULL
                    AND retired_by_user_id IS NOT NULL
                    AND retirement_reason IS NOT NULL
                    AND BTRIM(retirement_reason) <> ''
                )
            )
        SQL);

        DB::statement('ALTER TABLE returned_control_numbers DROP CONSTRAINT IF EXISTS returned_controls_submission_fingerprint_unique');
        DB::statement('DROP INDEX IF EXISTS returned_controls_submission_fingerprint_unique');

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX returned_controls_submission_fingerprint_unique
            ON returned_control_numbers (submission_fingerprint)
            WHERE staging_status <> 'retired'
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS returned_controls_submission_fingerprint_unique');
        DB::statement('ALTER TABLE returned_control_numbers DROP CONSTRAINT IF EXISTS returned_controls_staging_status_and_holds_check');

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_staging_status_and_holds_check
            CHECK (
                (
                    staging_status = 'staged_for_review'
                    AND jsonb_typeof(hold_reasons) = 'array'
                    AND jsonb_array_length(hold_reasons) = 0
                    AND member_id IS NOT NULL
                    AND fiscal_year_id IS NOT NULL
                    AND is_compound_reference = false
                    AND remittance_linkage_mode <> 'unlinked_pending_evidence'
                )
                OR (
                    staging_status = 'held'
                    AND jsonb_typeof(hold_reasons) = 'array'
                    AND jsonb_array_length(hold_reasons) > 0
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_submission_fingerprint_unique
            UNIQUE (submission_fingerprint)
        SQL);

        Schema::table('returned_control_numbers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('retired_by_user_id');
            $table->dropColumn(['retired_at', 'retirement_reason']);
        });
    }
};
