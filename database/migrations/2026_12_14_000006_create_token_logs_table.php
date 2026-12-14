<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('token_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('token_id')->constrained('tokens')->cascadeOnDelete();
            $table->string('prompt_topic', 320);
            $table->string('category', 64)->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->string('ai_provider', 64);
            $table->boolean('is_fallback')->default(false);
            $table->string('ai_status', 32);
            $table->string('error_code', 64)->nullable();
            $table->unsignedInteger('response_time_ms')->default(0);
            $table->timestampTz('created_at')->useCurrent();

            $table->index('token_id');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('token_logs');
    }
};
