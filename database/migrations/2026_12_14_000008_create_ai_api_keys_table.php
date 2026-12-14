<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_api_keys', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32);
            $table->string('label', 100);
            $table->text('api_key');
            $table->string('masked_key', 32);
            $table->string('model', 100)->nullable();
            $table->unsignedInteger('priority')->default(10);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('usage_count')->default(0);
            $table->timestampTz('last_used_at')->nullable();
            $table->string('last_error_code', 64)->nullable();
            $table->timestampTz('cooldown_until')->nullable();
            $table->timestampsTz();

            $table->index(['provider', 'is_active', 'priority'], 'ai_api_keys_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_api_keys');
    }
};
