<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tokens', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->unsignedInteger('max_uses')->default(3);
            $table->unsignedInteger('used_count')->default(0);
            $table->string('status', 32)->default('active');
            $table->string('source_trigger', 64)->default('manual');
            $table->string('reference_id', 128)->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampsTz();

            $table->unique(['source_trigger', 'reference_id'], 'tokens_trigger_reference_unique');
            $table->index(['status', 'expires_at'], 'tokens_status_expires_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE tokens ADD CONSTRAINT tokens_used_count_check CHECK (used_count >= 0 AND used_count <= max_uses)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tokens');
    }
};
