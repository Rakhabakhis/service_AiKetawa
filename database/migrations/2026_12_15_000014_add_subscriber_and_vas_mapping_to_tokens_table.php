<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tokens', function (Blueprint $table) {
            $table->string('subscriber_hash', 64)->nullable()->after('reference_id')->index();
            $table->string('subscriber_label', 64)->nullable()->after('subscriber_hash');
            $table->string('vas_trigger_code', 64)->nullable()->after('subscriber_label')->index();
            $table->string('event_type', 32)->nullable()->after('vas_trigger_code');

            $table->index(['subscriber_hash', 'status', 'expires_at'], 'tokens_subscriber_status_exp_idx');
        });
    }

    public function down(): void
    {
        Schema::table('tokens', function (Blueprint $table) {
            $table->dropIndex('tokens_subscriber_status_exp_idx');
            $table->dropIndex(['subscriber_hash']);
            $table->dropIndex(['vas_trigger_code']);
            $table->dropColumn(['subscriber_hash', 'subscriber_label', 'vas_trigger_code', 'event_type']);
        });
    }
};
