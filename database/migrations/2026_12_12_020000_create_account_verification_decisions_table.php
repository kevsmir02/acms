<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_verification_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->restrictOnDelete();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('purpose', 32);
            $table->string('permitted_use', 32);
            $table->string('target_email', 255);
            $table->string('channel_ownership', 32);
            $table->string('status', 24);
            $table->string('evidence_reference', 255);
            $table->boolean('is_synthetic')->default(false);
            $table->smallInteger('max_uses')->default(1);
            $table->smallInteger('uses_count')->default(0);
            $table->timestampTz('decided_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('consumed_at')->nullable();
            $table->foreignId('consumed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignId('revoked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revocation_reason', 255)->nullable();
            $table->timestampsTz();

            $table->index(['member_id', 'decided_at'], 'account_verification_decisions_member_decided_idx');
            $table->index(['target_email', 'status'], 'account_verification_decisions_email_status_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_purpose_check
            CHECK (purpose IN ('account_activation', 'account_recovery'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_permitted_use_check
            CHECK (permitted_use IN ('single_password_setup'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_channel_ownership_check
            CHECK (channel_ownership IN ('verified_member_owned', 'unverified', 'shared', 'third_party_managed'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_status_check
            CHECK (status IN ('approved', 'denied', 'consumed', 'revoked', 'superseded'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_target_email_normalized_check
            CHECK (target_email = LOWER(BTRIM(target_email)) AND BTRIM(target_email) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_evidence_reference_nonempty_check
            CHECK (BTRIM(evidence_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_approved_requires_verified_channel_check
            CHECK (status <> 'approved' OR channel_ownership = 'verified_member_owned')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_uses_bounds_check
            CHECK (max_uses = 1 AND uses_count >= 0 AND uses_count <= max_uses)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_consumed_consistency_check
            CHECK (
                (status = 'consumed' AND consumed_at IS NOT NULL AND uses_count = max_uses)
                OR (status <> 'consumed' AND consumed_at IS NULL AND uses_count = 0)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_revoked_consistency_check
            CHECK (
                (status IN ('revoked', 'superseded') AND revoked_at IS NOT NULL)
                OR (status NOT IN ('revoked', 'superseded') AND revoked_at IS NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_verification_decisions
            ADD CONSTRAINT account_verification_decisions_expiry_after_decision_check
            CHECK (expires_at > decided_at)
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX account_verification_decisions_one_active_member_purpose_idx
            ON account_verification_decisions (member_id, purpose)
            WHERE status = 'approved'
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX account_verification_decisions_one_active_target_email_idx
            ON account_verification_decisions (target_email)
            WHERE status = 'approved'
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('account_verification_decisions');
    }
};
