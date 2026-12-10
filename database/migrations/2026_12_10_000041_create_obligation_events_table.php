<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('obligation_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('obligation_id')
                ->constrained('obligations')
                ->restrictOnDelete();
            $table->foreignId('actor_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('event_type', 32);
            $table->timestampTz('occurred_at');
            $table->decimal('before_amount_owed', 12, 2);
            $table->decimal('after_amount_owed', 12, 2);
            $table->jsonb('before_component_breakdown')->nullable();
            $table->jsonb('after_component_breakdown')->nullable();
            $table->string('before_status', 16);
            $table->string('after_status', 16);
            $table->string('reason', 1000);
            $table->string('external_approval_reference', 255)->nullable();

            $table->index(['obligation_id', 'occurred_at', 'id'], 'obligation_events_obligation_occurred_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE obligation_events
            ADD CONSTRAINT obligation_events_event_type_check
            CHECK (event_type IN ('review_flagged', 'review_dismissed', 'revised', 'voided'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE obligation_events
            ADD CONSTRAINT obligation_events_amounts_non_negative_check
            CHECK (before_amount_owed >= 0 AND after_amount_owed >= 0)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE obligation_events
            ADD CONSTRAINT obligation_events_status_check
            CHECK (before_status IN ('active', 'voided') AND after_status IN ('active', 'voided'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE obligation_events
            ADD CONSTRAINT obligation_events_reason_not_blank_check
            CHECK (BTRIM(reason) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE obligation_events
            ADD CONSTRAINT obligation_events_component_breakdown_types_check
            CHECK (
                (before_component_breakdown IS NULL OR jsonb_typeof(before_component_breakdown) = 'array')
                AND (after_component_breakdown IS NULL OR jsonb_typeof(after_component_breakdown) = 'array')
            )
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('obligation_events');
    }
};
