<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->timestampTz('closed_at')->nullable()->after('standing');
            $table->foreignId('closed_by_user_id')
                ->nullable()
                ->after('closed_at')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('closure_reason', 500)->nullable()->after('closed_by_user_id');
            $table->string('closure_approval_reference', 255)->nullable()->after('closure_reason');
        });

        DB::statement('ALTER TABLE members DROP CONSTRAINT members_standing_check');

        DB::statement(<<<'SQL'
            ALTER TABLE members
            ADD CONSTRAINT members_standing_check
            CHECK (standing IN ('active', 'inactive', 'resigned', 'deceased'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE members
            ADD CONSTRAINT members_deceased_closure_metadata_check
            CHECK (
                (
                    standing = 'deceased'
                    AND closed_at IS NOT NULL
                    AND closure_reason IS NOT NULL
                    AND BTRIM(closure_reason) <> ''
                    AND closure_approval_reference IS NOT NULL
                    AND BTRIM(closure_approval_reference) <> ''
                )
                OR
                (
                    standing <> 'deceased'
                    AND closed_at IS NULL
                    AND closed_by_user_id IS NULL
                    AND closure_reason IS NULL
                    AND closure_approval_reference IS NULL
                )
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE members DROP CONSTRAINT IF EXISTS members_deceased_closure_metadata_check');
        DB::statement('ALTER TABLE members DROP CONSTRAINT IF EXISTS members_standing_check');

        DB::statement(<<<'SQL'
            ALTER TABLE members
            ADD CONSTRAINT members_standing_check
            CHECK (standing IN ('active', 'inactive', 'resigned'))
        SQL);

        Schema::table('members', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('closed_by_user_id');
            $table->dropColumn([
                'closed_at',
                'closure_reason',
                'closure_approval_reference',
            ]);
        });
    }
};
