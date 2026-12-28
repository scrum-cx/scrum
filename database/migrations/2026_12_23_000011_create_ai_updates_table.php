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
        Schema::create('ai_updates', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 20);
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->cascadeOnDelete();
            $table->date('week_start');
            $table->text('summary');
            $table->json('highlights')->nullable();
            $table->json('suggested_next_steps')->nullable();
            $table->json('risks')->nullable();
            $table->string('source', 20)->default('fallback');
            $table->string('model', 80)->nullable();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('generated_at')->useCurrent();
            $table->timestamps();

            $table->index(['scope', 'user_id', 'team_id', 'week_start']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_updates');
    }
};
