<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->string('theme', 80)->nullable()->after('title');
            $table->unsignedSmallInteger('points_per_correct')->default(1)->after('quiz_type');
            $table->boolean('is_auto_generated')->default(false)->after('is_published');
            $table->date('generated_for_date')->nullable()->after('is_auto_generated')->index();
        });

        Schema::create('quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained('quizzes')->cascadeOnDelete();
            $table->string('subscriber_hash', 64)->index();
            $table->unsignedSmallInteger('correct_count')->default(0);
            $table->unsignedSmallInteger('total_questions')->default(0);
            $table->unsignedInteger('points_awarded')->default(0);
            $table->jsonb('answers_json')->default('[]');
            $table->timestampTz('completed_at')->useCurrent();
            $table->timestampsTz();

            $table->unique(['quiz_id', 'subscriber_hash'], 'quiz_attempts_quiz_sub_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_attempts');

        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropIndex(['generated_for_date']);
            $table->dropColumn(['theme', 'points_per_correct', 'is_auto_generated', 'generated_for_date']);
        });
    }
};
