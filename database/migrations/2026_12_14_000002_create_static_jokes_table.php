<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('static_jokes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->string('slug', 160)->unique();
            $table->text('content');
            $table->string('access_level', 32)->default('public');
            $table->boolean('is_daily_featured')->default(false);
            $table->unsignedBigInteger('likes_count')->default(0);
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();

            $table->index(['access_level', 'is_daily_featured', 'published_at'], 'static_jokes_featured_idx');
            $table->index(['category_id', 'published_at'], 'static_jokes_category_published_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('static_jokes');
    }
};
