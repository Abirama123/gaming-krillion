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
      Schema::create('games', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('steam_app_id')->unique();
    $table->string('title')->index();
    $table->string('slug')->unique();
    $table->unsignedSmallInteger('release_year')->index();
    $table->text('developers')->nullable();
    $table->text('publishers')->nullable();
    $table->string('genres')->nullable();
    $table->unsignedTinyInteger('metacritic_score')->default(0)->index();
    $table->unsignedBigInteger('total_reviews')->default(0)->index();
    $table->decimal('base_rarity_score', 5, 2)->default(100.00);
    $table->timestamps();
});

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('games');
    }
};
