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
    Schema::create('prompts', function (Blueprint $table) {
    $table->id();
    $table->string('question_text');
    $table->enum('filter_type', [
        'tag', 'year_exact', 'year_before', 'year_after',
        'developer', 'publisher', 'metacritic_min',
    ]);
    $table->string('filter_value');
    $table->date('active_date')->nullable()->index();
    $table->unsignedTinyInteger('prompt_order')->nullable();
    $table->boolean('is_active')->default(true);
    $table->timestamps();
});

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('prompts');
    }
};
