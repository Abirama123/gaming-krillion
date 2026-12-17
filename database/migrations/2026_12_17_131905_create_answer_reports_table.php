<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('answer_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('prompt_id');
            $table->string('question_text')->nullable();
            $table->string('filter_type', 60)->nullable();
            $table->string('submitted_answer', 150);
            $table->string('normalized_answer', 150);
            $table->string('session_id', 100)->nullable();
            $table->string('reason', 255)->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->timestamps();

            $table->index(['status', 'prompt_id']);
            $table->index('normalized_answer');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('answer_reports');
    }
};
