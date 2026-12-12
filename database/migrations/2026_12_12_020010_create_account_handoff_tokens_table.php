<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_handoff_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('verification_decision_id')
                ->unique()
                ->constrained('account_verification_decisions')
                ->restrictOnDelete();
            $table->foreignId('member_id')->constrained('members')->restrictOnDelete();
            $table->string('purpose', 32);
            $table->string('permitted_use', 32);
            $table->string('target_email', 255);
            $table->char('token_hash', 64)->unique();
            $table->timestampTz('issued_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('redeemed_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();

            $table->index(['member_id', 'purpose'], 'account_handoff_tokens_member_purpose_idx');
            $table->index('expires_at', 'account_handoff_tokens_expires_at_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE account_handoff_tokens
            ADD CONSTRAINT account_handoff_tokens_purpose_check
            CHECK (purpose IN ('account_activation', 'account_recovery'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_handoff_tokens
            ADD CONSTRAINT account_handoff_tokens_permitted_use_check
            CHECK (permitted_use IN ('single_password_setup'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_handoff_tokens
            ADD CONSTRAINT account_handoff_tokens_target_email_normalized_check
            CHECK (target_email = LOWER(BTRIM(target_email)) AND BTRIM(target_email) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_handoff_tokens
            ADD CONSTRAINT account_handoff_tokens_hash_format_check
            CHECK (char_length(token_hash) = 64 AND token_hash ~ '^[0-9a-f]{64}$')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_handoff_tokens
            ADD CONSTRAINT account_handoff_tokens_expiry_after_issued_check
            CHECK (expires_at > issued_at)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE account_handoff_tokens
            ADD CONSTRAINT account_handoff_tokens_terminal_state_exclusive_check
            CHECK (NOT (redeemed_at IS NOT NULL AND revoked_at IS NOT NULL))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('account_handoff_tokens');
    }
};
