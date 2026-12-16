<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vas_triggers', function (Blueprint $table) {
            $table->id();
            $table->string('trigger_code', 64)->unique();
            $table->string('name', 120);
            $table->string('event_type', 32)->default('reg');
            $table->string('action_type', 32)->default('issue_token');
            $table->string('source_trigger', 64)->default('dcb');
            $table->unsignedInteger('default_max_uses')->nullable();
            $table->unsignedInteger('default_expires_in_days')->default(2);
            $table->string('renewal_policy', 32)->default('issue_new');
            $table->boolean('revoke_previous_on_issue')->default(false);
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->text('content_prompt')->nullable();
            $table->unsignedInteger('max_content_chars')->nullable();
            $table->boolean('fast_fallback_from_bank')->default(true);
            $table->boolean('include_magic_url')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('hit_count')->default(0);
            $table->timestampTz('last_triggered_at')->nullable();
            $table->timestampsTz();

            $table->index(['is_active', 'event_type'], 'vas_triggers_active_event_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vas_triggers');
    }
};
