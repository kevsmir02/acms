<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE member_admin_events DROP CONSTRAINT member_admin_events_event_type_check');

        DB::statement(<<<'SQL'
            ALTER TABLE member_admin_events
            ADD CONSTRAINT member_admin_events_event_type_check
            CHECK (event_type IN (
                'created',
                'updated',
                'sign_in_account_linked',
                'account_activation_authorized',
                'account_activation_revoked'
            ))
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE member_admin_events DROP CONSTRAINT member_admin_events_event_type_check');

        DB::statement(<<<'SQL'
            ALTER TABLE member_admin_events
            ADD CONSTRAINT member_admin_events_event_type_check
            CHECK (event_type IN ('created', 'updated', 'sign_in_account_linked'))
        SQL);
    }
};
