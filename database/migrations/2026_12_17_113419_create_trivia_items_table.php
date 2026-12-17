<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trivia_items', function (Blueprint $table) {
            $table->id();
            $table->string('domain', 50)->index();
            $table->unsignedInteger('external_id')->nullable();
            $table->string('name', 120);
            $table->string('slug', 140);
            $table->json('aliases')->nullable();
            $table->json('attributes');
            $table->decimal('base_rarity_score', 5, 2)->default(50.00);
            $table->timestamps();

            $table->unique(['domain', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trivia_items');
    }
};
