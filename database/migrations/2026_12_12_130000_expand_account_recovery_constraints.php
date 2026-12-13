<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE account_verification_decisions DROP CONSTRAINT account_verification_decisions_permitted_use_check');

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_permitted_use_check
            CHECK (permitted_use IN ('single_password_setup', 'single_password_reset'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_purpose_permitted_use_check
            CHECK (
                (purpose = 'account_activation' AND permitted_use = 'single_password_setup')
                OR (purpose = 'account_recovery' AND permitted_use = 'single_password_reset')
            )
        SQL);

        DB::statement('ALTER TABLE account_handoff_tokens DROP CONSTRAINT account_handoff_tokens_permitted_use_check');

        DB::statement(<<<'SQL'
            ALTER TABLE account_handoff_tokens
            ADD CONSTRAINT account_handoff_tokens_permitted_use_check
            CHECK (permitted_use IN ('single_password_setup', 'single_password_reset'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_handoff_tokens
            ADD CONSTRAINT account_handoff_tokens_purpose_permitted_use_check
            CHECK (
                (purpose = 'account_activation' AND permitted_use = 'single_password_setup')
                OR (purpose = 'account_recovery' AND permitted_use = 'single_password_reset')
            )
        SQL);

        DB::statement('ALTER TABLE member_admin_events DROP CONSTRAINT member_admin_events_event_type_check');

        DB::statement(<<<'SQL'
            ALTER TABLE member_admin_events
            ADD CONSTRAINT member_admin_events_event_type_check
            CHECK (event_type IN (
                'created',
                'updated',
                'sign_in_account_linked',
                'account_activation_authorized',
                'account_activation_revoked',
                'account_recovery_authorized',
                'account_recovery_revoked',
                'membership_closed'
            ))
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE member_admin_events DROP CONSTRAINT IF EXISTS member_admin_events_event_type_check');

        DB::statement(<<<'SQL'
            ALTER TABLE member_admin_events
            ADD CONSTRAINT member_admin_events_event_type_check
            CHECK (event_type IN (
                'created',
                'updated',
                'sign_in_account_linked',
                'account_activation_authorized',
                'account_activation_revoked',
                'membership_closed'
            ))
        SQL);

        DB::statement('ALTER TABLE account_handoff_tokens DROP CONSTRAINT IF EXISTS account_handoff_tokens_purpose_permitted_use_check');
        DB::statement('ALTER TABLE account_handoff_tokens DROP CONSTRAINT IF EXISTS account_handoff_tokens_permitted_use_check');

        DB::statement(<<<'SQL'
            ALTER TABLE account_handoff_tokens
            ADD CONSTRAINT account_handoff_tokens_permitted_use_check
            CHECK (permitted_use IN ('single_password_setup'))
        SQL);

        DB::statement('ALTER TABLE account_verification_decisions DROP CONSTRAINT IF EXISTS account_verification_decisions_purpose_permitted_use_check');
        DB::statement('ALTER TABLE account_verification_decisions DROP CONSTRAINT IF EXISTS account_verification_decisions_permitted_use_check');

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_permitted_use_check
            CHECK (permitted_use IN ('single_password_setup'))
        SQL);
    }
};
