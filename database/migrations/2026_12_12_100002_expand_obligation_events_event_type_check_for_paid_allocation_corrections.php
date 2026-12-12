<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE obligation_events DROP CONSTRAINT IF EXISTS obligation_events_event_type_check');

        DB::statement(<<<'SQL'
            ALTER TABLE obligation_events
            ADD CONSTRAINT obligation_events_event_type_check
            CHECK (event_type IN (
                'review_flagged',
                'review_dismissed',
                'revised',
                'voided',
                'allocation_reallocated_out',
                'allocation_reallocated_in'
            ))
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE obligation_events DROP CONSTRAINT IF EXISTS obligation_events_event_type_check');

        DB::statement(<<<'SQL'
            ALTER TABLE obligation_events
            ADD CONSTRAINT obligation_events_event_type_check
            CHECK (event_type IN ('review_flagged', 'review_dismissed', 'revised', 'voided'))
        SQL);
    }
};
