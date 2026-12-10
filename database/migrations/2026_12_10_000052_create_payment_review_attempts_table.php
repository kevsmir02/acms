<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_review_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_submission_id')
                ->constrained('payment_submissions')
                ->restrictOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->foreignId('previous_attempt_id')
                ->nullable()
                ->constrained('payment_review_attempts')
                ->restrictOnDelete();
            $table->boolean('is_current')->default(true);

            $table->foreignId('submitted_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('submitted_by_role', 32);
            $table->decimal('submitted_amount', 12, 2);
            $table->date('transfer_date')->nullable();
            $table->jsonb('claimed_obligations_snapshot');

            $table->timestampTz('submitted_at')->nullable();
            $table->boolean('submitted_date_unknown')->default(false);

            $table->string('proof_disk', 64)->nullable();
            $table->string('proof_storage_key', 255)->nullable();
            $table->string('proof_mime_type', 128)->nullable();
            $table->unsignedBigInteger('proof_size_bytes')->nullable();
            $table->char('proof_sha256', 64)->nullable();
            $table->boolean('proof_file_missing')->default(false);

            $table->string('decision', 32)->default('pending');
            $table->foreignId('decided_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decline_reason', 64)->nullable();
            $table->string('decision_notes', 1000)->nullable();

            $table->timestampsTz();

            $table->unique(['payment_submission_id', 'attempt_number'], 'payment_review_attempts_submission_attempt_number_unique');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE payment_review_attempts
            ADD CONSTRAINT payment_review_attempts_attempt_number_positive_check
            CHECK (attempt_number >= 1)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE payment_review_attempts
            ADD CONSTRAINT payment_review_attempts_chain_check
            CHECK (
                (attempt_number = 1 AND previous_attempt_id IS NULL)
                OR (attempt_number > 1 AND previous_attempt_id IS NOT NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE payment_review_attempts
            ADD CONSTRAINT payment_review_attempts_submitted_by_role_check
            CHECK (submitted_by_role IN ('member', 'staff_on_behalf'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE payment_review_attempts
            ADD CONSTRAINT payment_review_attempts_submitted_amount_positive_check
            CHECK (submitted_amount > 0)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE payment_review_attempts
            ADD CONSTRAINT payment_review_attempts_claimed_obligations_snapshot_check
            CHECK (
                jsonb_typeof(claimed_obligations_snapshot) = 'array'
                AND jsonb_array_length(claimed_obligations_snapshot) > 0
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE payment_review_attempts
            ADD CONSTRAINT payment_review_attempts_submitted_at_unknown_exclusivity_check
            CHECK (
                (submitted_at IS NOT NULL AND submitted_date_unknown = false)
                OR (submitted_at IS NULL AND submitted_date_unknown = true)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE payment_review_attempts
            ADD CONSTRAINT payment_review_attempts_proof_metadata_check
            CHECK (
                proof_file_missing = true
                OR (
                    proof_file_missing = false
                    AND proof_disk IS NOT NULL
                    AND BTRIM(proof_disk) <> ''
                    AND proof_storage_key IS NOT NULL
                    AND BTRIM(proof_storage_key) <> ''
                    AND proof_mime_type IS NOT NULL
                    AND proof_size_bytes IS NOT NULL
                    AND proof_size_bytes > 0
                    AND proof_sha256 IS NOT NULL
                    AND CHAR_LENGTH(proof_sha256) = 64
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE payment_review_attempts
            ADD CONSTRAINT payment_review_attempts_decision_check
            CHECK (decision IN ('pending', 'approved', 'declined'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE payment_review_attempts
            ADD CONSTRAINT payment_review_attempts_decision_state_check
            CHECK (
                (decision = 'pending' AND decided_at IS NULL AND decided_by_user_id IS NULL AND decline_reason IS NULL)
                OR (decision = 'approved' AND decline_reason IS NULL)
                OR (decision = 'declined' AND decline_reason IS NOT NULL AND decline_reason IN ('unreadable_or_wrong_proof', 'insufficient_amount', 'mismatch_or_other'))
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX payment_review_attempts_single_current_unique
            ON payment_review_attempts (payment_submission_id)
            WHERE is_current = true
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX payment_review_attempts_previous_attempt_unique
            ON payment_review_attempts (previous_attempt_id)
            WHERE previous_attempt_id IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX payment_review_attempts_submission_current_idx
            ON payment_review_attempts (payment_submission_id, is_current, decision)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_review_attempts');
    }
};
