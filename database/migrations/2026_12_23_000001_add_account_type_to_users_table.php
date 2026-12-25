<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('account_type', 20)->default('member')->after('email');
            $table->string('avatar_path')->nullable()->after('account_type');
            $table->dropUnique(['email']);
            $table->unique(['email', 'account_type']);
        });

        Schema::dropIfExists('password_reset_tokens');
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email');
            $table->string('account_type', 20)->default('member');
            $table->string('token');
            $table->timestamp('created_at')->nullable();
            $table->primary(['email', 'account_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('password_reset_tokens');
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email', 'account_type']);
            $table->dropColumn(['account_type', 'avatar_path']);
            $table->unique('email');
        });
    }
};
