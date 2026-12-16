<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leaderboard_scores', function (Blueprint $table) {
            $table->id();
            $table->string('period_key', 16);
            $table->string('subscriber_hash', 64);
            $table->string('subscriber_label', 64);
            $table->unsignedBigInteger('total_points')->default(0);
            $table->unsignedInteger('ai_prompts_count')->default(0);
            $table->unsignedInteger('tokens_activated_count')->default(0);
            $table->unsignedInteger('quizzes_completed_count')->default(0);
            $table->timestampTz('last_activity_at')->nullable();
            $table->timestampsTz();

            $table->unique(['period_key', 'subscriber_hash'], 'leaderboard_period_sub_unique');
            $table->index(['period_key', 'total_points', 'last_activity_at'], 'leaderboard_period_rank_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leaderboard_scores');
    }
};
