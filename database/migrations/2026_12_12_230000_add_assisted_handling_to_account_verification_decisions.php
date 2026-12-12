<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account_verification_decisions', function (Blueprint $table): void {
            $table->string('handling_mode', 24)->default('self_service')->after('permitted_use');
            $table->string('channel_failure_reason', 40)->nullable()->after('channel_ownership');
            $table->string('verification_method', 48)->nullable()->after('channel_failure_reason');
            $table->timestampTz('evidence_verified_at')->nullable()->after('evidence_reference');
        });

        DB::statement('ALTER TABLE account_verification_decisions DROP CONSTRAINT account_verification_decisions_approved_requires_verified_channel_check');

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_handling_mode_check
            CHECK (handling_mode IN ('self_service', 'assisted'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_channel_failure_reason_check
            CHECK (
                channel_failure_reason IS NULL
                OR channel_failure_reason IN (
                    'missing_email',
                    'shared_email',
                    'third_party_managed_email',
                    'inaccessible_email'
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_verification_method_check
            CHECK (
                verification_method IS NULL
                OR verification_method IN (
                    'in_person_id_and_roster_match',
                    'official_member_callback',
                    'signed_written_request'
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_assisted_metadata_consistency_check
            CHECK (
                (
                    handling_mode = 'self_service'
                    AND channel_failure_reason IS NULL
                    AND verification_method IS NULL
                    AND evidence_verified_at IS NULL
                )
                OR (
                    handling_mode = 'assisted'
                    AND channel_failure_reason IS NOT NULL
                    AND verification_method IS NOT NULL
                    AND evidence_verified_at IS NOT NULL
                    AND evidence_verified_at <= decided_at
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_approved_requires_verified_channel_check
            CHECK (
                status <> 'approved'
                OR (handling_mode = 'self_service' AND channel_ownership = 'verified_member_owned')
                OR (
                    handling_mode = 'assisted'
                    AND channel_ownership IN ('unverified', 'shared', 'third_party_managed')
                    AND channel_failure_reason IS NOT NULL
                    AND verification_method IS NOT NULL
                    AND evidence_verified_at IS NOT NULL
                )
            )
        SQL);

        DB::statement('ALTER TABLE member_admin_events DROP CONSTRAINT member_admin_events_event_type_check');

        DB::statement('ALTER TABLE member_admin_events ALTER COLUMN event_type TYPE VARCHAR(48)');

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
                'assisted_account_activation_authorized',
                'assisted_account_activation_revoked',
                'assisted_account_recovery_authorized',
                'assisted_account_recovery_revoked',
                'membership_closed'
            ))
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE member_admin_events DROP CONSTRAINT IF EXISTS member_admin_events_event_type_check');

        DB::statement('ALTER TABLE member_admin_events ALTER COLUMN event_type TYPE VARCHAR(32)');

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

        DB::statement('ALTER TABLE account_verification_decisions DROP CONSTRAINT IF EXISTS account_verification_decisions_approved_requires_verified_channel_check');
        DB::statement('ALTER TABLE account_verification_decisions DROP CONSTRAINT IF EXISTS account_verification_decisions_assisted_metadata_consistency_check');
        DB::statement('ALTER TABLE account_verification_decisions DROP CONSTRAINT IF EXISTS account_verification_decisions_verification_method_check');
        DB::statement('ALTER TABLE account_verification_decisions DROP CONSTRAINT IF EXISTS account_verification_decisions_channel_failure_reason_check');
        DB::statement('ALTER TABLE account_verification_decisions DROP CONSTRAINT IF EXISTS account_verification_decisions_handling_mode_check');

        Schema::table('account_verification_decisions', function (Blueprint $table): void {
            $table->dropColumn([
                'handling_mode',
                'channel_failure_reason',
                'verification_method',
                'evidence_verified_at',
            ]);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_approved_requires_verified_channel_check
            CHECK (status <> 'approved' OR channel_ownership = 'verified_member_owned')
        SQL);
    }
};
