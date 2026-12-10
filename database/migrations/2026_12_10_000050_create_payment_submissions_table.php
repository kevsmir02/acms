<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_id')
                ->constrained('members')
                ->restrictOnDelete();
            $table->foreignId('created_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('submitted_by_role', 32);
            $table->decimal('submitted_amount', 12, 2);
            $table->date('transfer_date')->nullable();
            $table->string('status', 32)->default('awaiting_review');

            $table->string('legacy_source_dataset', 128)->nullable();
            $table->string('legacy_source_collection', 128)->nullable();
            $table->string('legacy_source_record_ref', 128)->nullable();

            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE payment_submissions
            ADD CONSTRAINT payment_submissions_submitted_by_role_check
            CHECK (submitted_by_role IN ('member', 'staff_on_behalf'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE payment_submissions
            ADD CONSTRAINT payment_submissions_submitted_amount_positive_check
            CHECK (submitted_amount > 0)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE payment_submissions
            ADD CONSTRAINT payment_submissions_status_check
            CHECK (status IN ('awaiting_review', 'declined', 'confirmed'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE payment_submissions
            ADD CONSTRAINT payment_submissions_legacy_source_triple_check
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
            CREATE UNIQUE INDEX payment_submissions_legacy_source_unique
            ON payment_submissions (legacy_source_dataset, legacy_source_collection, legacy_source_record_ref)
            WHERE legacy_source_dataset IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX payment_submissions_member_status_idx
            ON payment_submissions (member_id, status, id DESC)
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX payment_submissions_status_created_idx
            ON payment_submissions (status, created_at ASC, id ASC)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_submissions');
    }
};
