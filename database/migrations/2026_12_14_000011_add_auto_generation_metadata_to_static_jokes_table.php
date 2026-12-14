<?php

use App\Models\StaticJoke;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('static_jokes', function (Blueprint $table) {
            $table->string('source_type', 24)->default('manual')->after('access_level')->index();
            $table->string('ai_provider', 32)->nullable()->after('source_type');
            $table->string('content_hash', 64)->nullable()->after('ai_provider')->index();
            $table->date('generated_for_date')->nullable()->after('content_hash');

            $table->index(['category_id', 'generated_for_date'], 'static_jokes_cat_gen_date_idx');
        });

        DB::table('static_jokes')
            ->select(['id', 'content'])
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('static_jokes')
                        ->where('id', $row->id)
                        ->update(['content_hash' => StaticJoke::computeContentHash((string) $row->content)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('static_jokes', function (Blueprint $table) {
            $table->dropIndex('static_jokes_cat_gen_date_idx');
            $table->dropIndex(['source_type']);
            $table->dropIndex(['content_hash']);
            $table->dropColumn(['source_type', 'ai_provider', 'content_hash', 'generated_for_date']);
        });
    }
};
