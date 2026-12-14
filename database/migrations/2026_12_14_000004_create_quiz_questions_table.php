<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quiz_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained('quizzes')->cascadeOnDelete();
            $table->text('question_text');
            $table->jsonb('options_json')->default('[]');
            $table->unsignedInteger('order_index')->default(0);
            $table->timestampsTz();

            $table->index(['quiz_id', 'order_index'], 'quiz_questions_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_questions');
    }
};
