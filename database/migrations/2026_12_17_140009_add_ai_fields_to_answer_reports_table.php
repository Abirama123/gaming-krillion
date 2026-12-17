<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('answer_reports', function (Blueprint $table) {
            if (!Schema::hasColumn('answer_reports', 'ai_verdict')) {
                $table->string('ai_verdict', 20)->nullable()->after('status');
            }
            if (!Schema::hasColumn('answer_reports', 'ai_confidence')) {
                $table->decimal('ai_confidence', 4, 2)->nullable()->after('ai_verdict');
            }
            if (!Schema::hasColumn('answer_reports', 'ai_matched_name')) {
                $table->string('ai_matched_name', 150)->nullable()->after('ai_confidence');
            }
            if (!Schema::hasColumn('answer_reports', 'ai_reason')) {
                $table->string('ai_reason', 255)->nullable()->after('ai_matched_name');
            }
            if (!Schema::hasColumn('answer_reports', 'ai_checked_at')) {
                $table->timestamp('ai_checked_at')->nullable()->after('ai_reason');
            }
        });
    }

    public function down(): void
    {
        Schema::table('answer_reports', function (Blueprint $table) {
            $table->dropColumn([
                'ai_verdict',
                'ai_confidence',
                'ai_matched_name',
                'ai_reason',
                'ai_checked_at',
            ]);
        });
    }
};
