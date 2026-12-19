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
    Schema::table('answer_reports', function (Blueprint $table) {
        if (!Schema::hasColumn('answer_reports', 'ai_rarity_score')) {
            $table->decimal('ai_rarity_score', 5, 2)->nullable()->after('ai_matched_name');
        }
    });
}

public function down(): void
{
    Schema::table('answer_reports', function (Blueprint $table) {
        $table->dropColumn('ai_rarity_score');
    });
}

};
