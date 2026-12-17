<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->text('platforms')->nullable()->after('genres');$table->unsignedInteger('playtime')->default(0)->after('platforms');
            $table->string('esrb_rating', 50)->nullable()->after('playtime');$table->text('stores')->nullable()->after('esrb_rating');
            $table->decimal('rawg_rating', 3, 2)->default(0)->after('stores');$table->unsignedTinyInteger('release_month')->nullable()->after('release_year');
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {$table->dropColumn([
                'platforms',
                'playtime',
                'esrb_rating',
                'stores',
                'rawg_rating',
                'release_month',
            ]);
        });
    }
};
