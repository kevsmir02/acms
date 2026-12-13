<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_admin_events', function (Blueprint $table): void {
            $table->jsonb('prior_values')->nullable()->after('changed_fields');
            $table->jsonb('new_values')->nullable()->after('prior_values');
            $table->string('change_reason', 500)->nullable()->after('external_approval_reference');
            $table->boolean('is_protected_change')->default(false)->after('change_reason');
        });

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
                'membership_closed'
            ))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE member_admin_events
            ADD CONSTRAINT member_admin_events_prior_values_is_object_check
            CHECK (prior_values IS NULL OR jsonb_typeof(prior_values) = 'object')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE member_admin_events
            ADD CONSTRAINT member_admin_events_new_values_is_object_check
            CHECK (new_values IS NULL OR jsonb_typeof(new_values) = 'object')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE member_admin_events
            ADD CONSTRAINT member_admin_events_protected_requires_approval_and_reason_check
            CHECK (
                is_protected_change = FALSE
                OR (
                    external_approval_reference IS NOT NULL
                    AND BTRIM(external_approval_reference) <> ''
                    AND change_reason IS NOT NULL
                    AND BTRIM(change_reason) <> ''
                    AND prior_values IS NOT NULL
                    AND new_values IS NOT NULL
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE member_admin_events
            ADD CONSTRAINT member_admin_events_membership_closed_requires_protected_check
            CHECK (
                event_type <> 'membership_closed'
                OR is_protected_change = TRUE
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE member_admin_events DROP CONSTRAINT IF EXISTS member_admin_events_membership_closed_requires_protected_check');
        DB::statement('ALTER TABLE member_admin_events DROP CONSTRAINT IF EXISTS member_admin_events_protected_requires_approval_and_reason_check');
        DB::statement('ALTER TABLE member_admin_events DROP CONSTRAINT IF EXISTS member_admin_events_new_values_is_object_check');
        DB::statement('ALTER TABLE member_admin_events DROP CONSTRAINT IF EXISTS member_admin_events_prior_values_is_object_check');
        DB::statement('ALTER TABLE member_admin_events DROP CONSTRAINT IF EXISTS member_admin_events_event_type_check');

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

        Schema::table('member_admin_events', function (Blueprint $table): void {
            $table->dropColumn([
                'prior_values',
                'new_values',
                'change_reason',
                'is_protected_change',
            ]);
        });
    }
};
