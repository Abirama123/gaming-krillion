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
    Schema::create('answer_logs', function (Blueprint $table) {
    $table->id();
    $table->foreignId('prompt_id')->constrained('prompts')->cascadeOnDelete();
    $table->foreignId('game_id')->constrained('games')->cascadeOnDelete();
    $table->string('session_id', 100)->index();
    $table->decimal('awarded_score', 5, 2);
    $table->timestamp('created_at')->useCurrent();

    $table->index(['prompt_id', 'game_id']);
    $table->unique(['prompt_id', 'session_id']);
});

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('answer_logs');
    }
};
