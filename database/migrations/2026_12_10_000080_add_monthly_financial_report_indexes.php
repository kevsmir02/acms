<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE INDEX payment_review_attempts_submitted_at_report_idx
            ON payment_review_attempts (submitted_at ASC, id ASC)
            WHERE submitted_date_unknown = false
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX payment_review_attempts_submitted_date_unknown_idx
            ON payment_review_attempts (id ASC)
            WHERE submitted_date_unknown = true
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX confirmed_payments_approved_at_report_idx
            ON confirmed_payments (approved_at ASC, id ASC)
            WHERE approval_date_unknown = false
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX confirmed_payments_approval_date_unknown_idx
            ON confirmed_payments (id ASC)
            WHERE approval_date_unknown = true
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX obligations_assigned_at_active_report_idx
            ON obligations (assigned_at ASC, id ASC)
            WHERE status = 'active' AND assigned_date_unknown = false
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX obligations_assigned_date_unknown_active_idx
            ON obligations (id ASC)
            WHERE status = 'active' AND assigned_date_unknown = true
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS obligations_assigned_date_unknown_active_idx');
        DB::statement('DROP INDEX IF EXISTS obligations_assigned_at_active_report_idx');
        DB::statement('DROP INDEX IF EXISTS confirmed_payments_approval_date_unknown_idx');
        DB::statement('DROP INDEX IF EXISTS confirmed_payments_approved_at_report_idx');
        DB::statement('DROP INDEX IF EXISTS payment_review_attempts_submitted_date_unknown_idx');
        DB::statement('DROP INDEX IF EXISTS payment_review_attempts_submitted_at_report_idx');
    }
};
