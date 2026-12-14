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
                ['category_id', 'likes_count', 'published_at', 'id'],
                'static_jokes_cat_likes_pub_idx'
            );
            $table->index(
                ['access_level', 'likes_count', 'published_at', 'id'],
                'static_jokes_likes_pub_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('static_jokes', function (Blueprint $table) {
            $table->dropIndex('static_jokes_cat_likes_pub_idx');
            $table->dropIndex('static_jokes_likes_pub_idx');
        });
    }
};
