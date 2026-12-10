<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('email', 255)->unique();
            $table->string('password');
            $table->timestampTz('email_verified_at')->nullable();
            $table->timestampTz('activated_at')->nullable();
            $table->foreignId('member_id')->nullable()->unique()->constrained('members')->nullOnDelete();
            $table->rememberToken();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
