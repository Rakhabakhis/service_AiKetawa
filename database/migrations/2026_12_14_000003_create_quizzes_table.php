<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 160)->unique();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('quiz_type', 32)->default('trivia');
            $table->jsonb('results_json')->default('[]');
            $table->string('access_level', 32)->default('public');
            $table->boolean('is_published')->default(false);
            $table->timestampsTz();

            $table->index(['access_level', 'is_published'], 'quizzes_access_published_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quizzes');
    }
};
