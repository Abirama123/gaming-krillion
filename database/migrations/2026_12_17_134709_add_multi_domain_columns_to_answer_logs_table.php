<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('answer_logs', function (Blueprint $table) {
            if (Schema::hasColumn('answer_logs', 'game_id')) {
                $table->unsignedBigInteger('game_id')->nullable()->change();
            }
            if (!Schema::hasColumn('answer_logs', 'domain')) {
                $table->string('domain', 40)->nullable()->after('prompt_id');
            }
            if (!Schema::hasColumn('answer_logs', 'item_id')) {
                $table->unsignedBigInteger('item_id')->nullable()->after('domain');
            }
            if (!Schema::hasColumn('answer_logs', 'item_name')) {
                $table->string('item_name', 150)->nullable()->after('item_id');
            }
            if (!Schema::hasColumn('answer_logs', 'updated_at')) {
                $table->timestamp('updated_at')->nullable()->after('created_at');
            }

            $table->index(['prompt_id', 'domain', 'item_id'], 'answer_logs_prompt_domain_item_idx');
        });
    }

    public function down(): void
    {
        Schema::table('answer_logs', function (Blueprint $table) {
            $table->dropIndex('answer_logs_prompt_domain_item_idx');
            $table->dropColumn(['domain', 'item_id', 'item_name', 'updated_at']);
        });
    }
};
