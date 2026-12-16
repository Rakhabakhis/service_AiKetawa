<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leaderboard_scores', function (Blueprint $table) {
            $table->string('display_name', 32)->nullable()->after('subscriber_label');
        });
    }

    public function down(): void
    {
        Schema::table('leaderboard_scores', function (Blueprint $table) {
            $table->dropColumn('display_name');
        });
    }
};
