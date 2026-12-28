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
        Schema::create('weekly_check_ins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('week_start');
            $table->text('completed_work');
            $table->text('next_steps');
            $table->text('blockers')->nullable();
            $table->unsignedTinyInteger('mood_rating')->default(3);
            $table->timestamps();

            $table->unique(['team_id', 'user_id', 'week_start']);
            $table->index(['team_id', 'week_start']);
        });

        Schema::create('peer_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('from_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('to_user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('message');
            $table->boolean('is_manager_feedback')->default(false);
            $table->timestamps();

            $table->index(['team_id', 'to_user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('peer_feedback');
        Schema::dropIfExists('weekly_check_ins');
    }
};
