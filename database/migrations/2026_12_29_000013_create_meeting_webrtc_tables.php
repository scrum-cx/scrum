<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('peer_id', 64)->unique();
            $table->boolean('is_muted')->default(false);
            $table->timestamp('last_seen_at')->index();
            $table->timestamps();

            $table->index(['meeting_id', 'last_seen_at']);
        });

        Schema::create('meeting_signals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->string('from_peer_id', 64)->index();
            $table->string('to_peer_id', 64)->index();
            $table->string('type', 20); // offer | answer | ice
            $table->longText('payload');
            $table->timestamp('created_at')->nullable();

            $table->index(['meeting_id', 'to_peer_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_signals');
        Schema::dropIfExists('meeting_participants');
    }
};
