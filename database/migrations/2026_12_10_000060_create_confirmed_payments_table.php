<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('confirmed_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_submission_id')
                ->nullable()
                ->constrained('payment_submissions')
                ->restrictOnDelete();
            $table->foreignId('payment_review_attempt_id')
                ->nullable()
                ->constrained('payment_review_attempts')
                ->restrictOnDelete();
            $table->foreignId('member_id')
                ->constrained('members')
                ->restrictOnDelete();
            $table->decimal('confirmed_amount', 12, 2);
            $table->foreignId('approved_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->boolean('approval_date_unknown')->default(false);

            $table->string('legacy_source_dataset', 128)->nullable();
            $table->string('legacy_source_collection', 128)->nullable();
            $table->string('legacy_source_record_ref', 128)->nullable();

            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE confirmed_payments
            ADD CONSTRAINT confirmed_payments_confirmed_amount_positive_check
            CHECK (confirmed_amount > 0)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE confirmed_payments
            ADD CONSTRAINT confirmed_payments_approved_at_unknown_exclusivity_check
            CHECK (
                (approved_at IS NOT NULL AND approval_date_unknown = false)
                OR (approved_at IS NULL AND approval_date_unknown = true)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE confirmed_payments
            ADD CONSTRAINT confirmed_payments_legacy_source_triple_check
            CHECK (
                (
                    legacy_source_dataset IS NULL
                    AND legacy_source_collection IS NULL
                    AND legacy_source_record_ref IS NULL
                )
                OR (
                    legacy_source_dataset IS NOT NULL
                    AND legacy_source_collection IS NOT NULL
                    AND legacy_source_record_ref IS NOT NULL
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX confirmed_payments_payment_submission_id_unique
            ON confirmed_payments (payment_submission_id)
            WHERE payment_submission_id IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX confirmed_payments_payment_review_attempt_id_unique
            ON confirmed_payments (payment_review_attempt_id)
            WHERE payment_review_attempt_id IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX confirmed_payments_legacy_source_unique
            ON confirmed_payments (legacy_source_dataset, legacy_source_collection, legacy_source_record_ref)
            WHERE legacy_source_dataset IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX confirmed_payments_member_approved_idx
            ON confirmed_payments (member_id, approved_at DESC, id DESC)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('confirmed_payments');
    }
};
