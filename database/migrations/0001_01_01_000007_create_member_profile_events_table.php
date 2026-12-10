<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_profile_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('member_id')->constrained('members')->restrictOnDelete();
            $table->timestampTz('occurred_at');
            $table->jsonb('changed_fields');

            $table->index(['member_id', 'occurred_at'], 'member_profile_events_member_occurred_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE member_profile_events
            ADD CONSTRAINT member_profile_events_changed_fields_is_nonempty_array_check
            CHECK (jsonb_typeof(changed_fields) = 'array' AND jsonb_array_length(changed_fields) > 0)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('member_profile_events');
    }
};
