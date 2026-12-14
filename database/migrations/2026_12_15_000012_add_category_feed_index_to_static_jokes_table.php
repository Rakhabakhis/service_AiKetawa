<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('static_jokes', function (Blueprint $table) {
            $table->index(
                ['category_id', 'access_level', 'published_at', 'id'],
                'static_jokes_cat_access_pub_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('static_jokes', function (Blueprint $table) {
            $table->dropIndex('static_jokes_cat_access_pub_idx');
        });
    }
};
