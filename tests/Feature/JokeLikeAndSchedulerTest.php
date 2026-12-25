<?php

namespace Tests\Feature;

use App\DTOs\AiJokeResult;
use App\Enums\AccessLevel;
use App\Enums\TokenStatus;
use App\Models\Category;
use App\Models\SiteSetting;
use App\Models\StaticJoke;
use App\Services\Ai\ContentGuardrailService;
use App\Services\Ai\Providers\GeminiProvider;
use App\Services\Content\DailyStaticJokeGeneratorService;
use App\Services\Content\JokeLikeService;
use App\Services\Content\PublicContentCacheService;
use App\Services\Token\TokenService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SiteSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class JokeLikeAndSchedulerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CategorySeeder::class, SiteSettingSeeder::class]);
        Redis::del(JokeLikeService::BUFFER_KEY);
    }

    public function test_like_endpoint_buffers_in_redis_deduplicates_and_flushes_to_postgres(): void
    {
        $category = Category::query()->firstOrFail();
        $joke = StaticJoke::query()->create([
            'category_id' => $category->id,
            'slug' => 'jokes-kopi-senin',
            'content' => 'Kopi hitam itu jujur, pahitnya di depan bukan di belakang.',
            'access_level' => AccessLevel::Public,
            'is_daily_featured' => true,
            'likes_count' => 10,
            'published_at' => now()->subMinute(),
        ]);

        $firstLike = $this->postJson("/api/jokes/{$joke->id}/like");
        $firstLike->assertOk()
            ->assertJsonPath('liked', true)
            ->assertJsonPath('already_liked', false)
            ->assertJsonPath('likes_count', 11);

        // Same IP repeated like is deduplicated
        $repeatLike = $this->postJson("/api/jokes/{$joke->id}/like");
        $repeatLike->assertOk()
            ->assertJsonPath('already_liked', true)
            ->assertJsonPath('likes_count', 11);

        // Flush buffer to PostgreSQL
        $this->artisan('jokes:flush-likes')->assertSuccessful();

        $this->assertSame(11, $joke->fresh()->likes_count);
        $this->assertSame(0, app(JokeLikeService::class)->getBufferedCount($joke->id));

        // Public detail page renders OG tags
        $this->get("/jokes/{$joke->slug}")
            ->assertOk()
            ->assertSee('og:title', false)
            ->assertSee('Kopi hitam itu jujur');
    }

    public function test_schedule_aware_cache_ttl_caps_at_next_scheduled_publish_time(): void
    {
        $category = Category::query()->firstOrFail();

        StaticJoke::query()->create([
            'category_id' => $category->id,
            'slug' => 'jadwal-nanti',
            'content' => 'Jokes terjadwal 120 detik lagi.',
            'access_level' => AccessLevel::Public,
            'published_at' => now()->addSeconds(120),
        ]);

        $ttl = app(PublicContentCacheService::class)->resolveScheduleAwareTtl(3600);
        $this->assertGreaterThan(0, $ttl);
        $this->assertLessThanOrEqual(120, $ttl);
    }

    public function test_daily_fallback_joke_command_skips_when_curated_exists_and_generates_when_missing(): void
    {
        $categoryCount = Category::query()->count();
        $this->assertGreaterThan(1, $categoryCount);

        $mock = $this->createMock(GeminiProvider::class);
        $mock->method('name')->willReturn('gemini');
        $index = 0;
        $jokes = [
            'Dompetku itu kayak bawang, tiap dibuka selalu bikin mata berkaca-kaca.',
            'Cinta sejati itu kayak sinyal 4G di desa, dicari terus walau kadang hilang.',
            'Rapat hari Senin di kantor mirip iklan pasta gigi, panjang tapi ujungnya tugas baru.',
            'Teman sejati itu yang bilang sudah di jalan padahal baru selesai mandi di rumah.',
            'Grup keluarga itu unik, setengah isinya stiker selamat pagi setengahnya resep herbal.',
        ];
        $mock->expects($this->exactly($categoryCount))
            ->method('generateJoke')
            ->willReturnCallback(function () use (&$index, $jokes): AiJokeResult {
                $content = $jokes[$index % count($jokes)] . ' #' . ($index + 1);
                $index++;

                return new AiJokeResult(
                    success: true,
                    provider: 'gemini',
                    content: $content,
                    latencyMs: 80,
                );
            });
        $this->app->instance(GeminiProvider::class, $mock);

        $this->artisan('jokes:daily-fallback')->assertSuccessful();
        $this->assertSame($categoryCount, StaticJoke::query()->where('source_type', 'ai_auto')->count());
        $this->assertSame(1, StaticJoke::query()->dailyFeatured()->count());
        $this->assertSame($categoryCount, StaticJoke::query()->published()->count());

        // Running again on the same day skips all AI calls because every category is already populated
        $this->artisan('jokes:daily-fallback')->assertSuccessful();
        $this->assertSame($categoryCount, StaticJoke::query()->count());
    }

    public function test_daily_joke_generator_supports_dynamic_draft_review_and_featured_modes(): void
    {
        SiteSetting::query()->updateOrCreate(['key' => 'auto_daily_jokes_publish_mode'], ['value' => 'draft_review']);
        SiteSetting::query()->updateOrCreate(['key' => 'auto_daily_jokes_featured_mode'], ['value' => 'all_categories']);

        $categoryCount = Category::query()->count();
        $counter = 0;
        $mock = $this->createMock(GeminiProvider::class);
        $mock->method('name')->willReturn('gemini');
        $mock->method('generateJoke')->willReturnCallback(function () use (&$counter): AiJokeResult {
            $counter++;

            return new AiJokeResult(
                success: true,
                provider: 'gemini',
                content: "Jokes unik draft review ke-{$counter} tentang kopi dan deadline kantor.",
                latencyMs: 70,
            );
        });
        $this->app->instance(GeminiProvider::class, $mock);

        $result = app(DailyStaticJokeGeneratorService::class)->generateForToday();

        $this->assertSame($categoryCount, $result['created']);
        $this->assertSame('draft_review', $result['publish_mode']);
        $this->assertSame('all_categories', $result['featured_mode']);
        $this->assertSame($categoryCount, StaticJoke::query()->draft()->count());
        $this->assertSame(0, StaticJoke::query()->published()->count());
        $this->assertSame($categoryCount, StaticJoke::query()->dailyFeatured()->count());
    }

    public function test_daily_joke_generator_blocks_duplicates_similar_jokes_and_unsafe_sara_porn(): void
    {
        $guardrail = app(ContentGuardrailService::class);
        $this->assertFalse($guardrail->isSafeForAutoGeneratedJoke('Konten p0rn0gr4f1 tidak pantas sama sekali.'));
        $this->assertFalse($guardrail->isSafeForAutoGeneratedJoke('Maaf, saya tidak dapat membuat lelucon tersebut.'));
        $this->assertFalse($guardrail->isSafeForAutoGeneratedJoke('Kunjungi https://spam.example.com untuk slot gacor.'));

        $categories = Category::query()->orderBy('sort_order')->get();
        $firstCategory = $categories->firstOrFail();

        // Mark other categories populated for today so generator only tests firstCategory
        foreach ($categories->skip(1) as $cat) {
            StaticJoke::query()->create([
                'category_id' => $cat->id,
                'slug' => 'seeded-' . $cat->slug,
                'content' => "Konten manual harian untuk {$cat->name}.",
                'access_level' => AccessLevel::Public,
                'published_at' => now(),
            ]);
        }

        // Seed yesterday joke to test near-duplicate detection
        StaticJoke::query()->create([
            'category_id' => $firstCategory->id,
            'slug' => 'yesterday-joke',
            'content' => 'Kalender selalu sabar menghadapi hari karena punya banyak tanggal.',
            'access_level' => AccessLevel::Public,
            'published_at' => now()->subDay(),
        ]);

        $responses = [
            // Attempt 1: unsafe baseline porn/leetspeak
            'Jokes receh soal b0k3p biar melek malam ini.',
            // Attempt 2: near-duplicate of yesterday's joke
            'Kalender selalu sabar menghadapi masalah karena punya banyak tanggal!',
            // Attempt 3: clean unique joke passes!
            'Printer kantor punya indra keenam, dia cuma error pas dokumen mau dipakai bos lima menit lagi.',
        ];
        $call = 0;

        $mock = $this->createMock(GeminiProvider::class);
        $mock->method('name')->willReturn('gemini');
        $mock->expects($this->exactly(3))
            ->method('generateJoke')
            ->willReturnCallback(function () use (&$call, $responses): AiJokeResult {
                return new AiJokeResult(
                    success: true,
                    provider: 'gemini',
                    content: $responses[$call++] ?? 'Fallback',
                    latencyMs: 60,
                );
            });
        $this->app->instance(GeminiProvider::class, $mock);

        $result = app(DailyStaticJokeGeneratorService::class)->generateForToday();

        $this->assertSame(1, $result['created']);
        $this->assertDatabaseHas('static_jokes', [
            'category_id' => $firstCategory->id,
            'source_type' => 'ai_auto',
            'content' => 'Printer kantor punya indra keenam, dia cuma error pas dokumen mau dipakai bos lima menit lagi.',
        ]);
        $this->assertDatabaseMissing('static_jokes', [
            'content' => 'Jokes receh soal b0k3p biar melek malam ini.',
        ]);
    }

    public function test_sync_expired_tokens_command_marks_past_tokens_as_expired(): void
    {
        $tokenService = app(TokenService::class);
        $expired = $tokenService->generate(maxUses: 3, expiresAt: now()->subHour());
        $valid = $tokenService->generate(maxUses: 3, expiresAt: now()->addDay());

        $this->artisan('tokens:sync-expired')->assertSuccessful();

        $this->assertSame(TokenStatus::Expired, $expired->fresh()->status);
        $this->assertSame(TokenStatus::Active, $valid->fresh()->status);
    }

    public function test_homepage_and_category_archive_render_capped_cached_jokes_per_category_without_leaking_drafts(): void
    {
        $receh = Category::query()->where('slug', 'receh')->firstOrFail();
        $kantor = Category::query()->where('slug', 'kantor')->firstOrFail();

        // Create 6 published public jokes in Receh to verify homepage feed caps at 4 per category while counting all 6
        foreach (range(1, 6) as $i) {
            StaticJoke::query()->create([
                'category_id' => $receh->id,
                'slug' => "receh-joke-{$i}",
                'content' => "Konten receh ke-{$i} untuk menguji batas cache feed.",
                'access_level' => AccessLevel::Public,
                'published_at' => now()->subMinutes(10 - $i),
            ]);
        }

        // Draft and exclusive jokes should never leak into the homepage public category feed
        StaticJoke::query()->create([
            'category_id' => $receh->id,
            'slug' => 'receh-draft-secret',
            'content' => 'Konten draft rahasia yang tidak boleh tampil di beranda.',
            'access_level' => AccessLevel::Public,
            'published_at' => null,
        ]);
        StaticJoke::query()->create([
            'category_id' => $kantor->id,
            'slug' => 'kantor-exclusive-joke',
            'content' => 'Konten eksklusif kantor khusus pemegang token aktif.',
            'access_level' => AccessLevel::TokenActive,
            'published_at' => now()->subMinute(),
        ]);

        $feed = app(PublicContentCacheService::class)->getCategoryJokesFeed(4);
        $this->assertSame(6, $feed[$receh->id]['total']);
        $this->assertCount(4, $feed[$receh->id]['jokes']);
        $this->assertSame('Konten receh ke-6 untuk menguji batas cache feed.', $feed[$receh->id]['jokes'][0]['content']);

        // Subsequent homepage render uses Redis cache and stays fast
        $this->get('/')
            ->assertOk()
            ->assertSee('Konten receh ke-6 untuk menguji batas cache feed.')
            ->assertDontSee('Konten draft rahasia yang tidak boleh tampil di beranda.')
            ->assertSee(route('jokes.category', ['slug' => 'receh']), false);

        // Archive page /kategori/receh paginates published jokes cleanly
        $this->get(route('jokes.category', ['slug' => 'receh']))
            ->assertOk()
            ->assertSee('Jokes Receh')
            ->assertSee('Konten receh ke-1 untuk menguji batas cache feed.')
            ->assertDontSee('Konten draft rahasia yang tidak boleh tampil di beranda.');

        // Archive page /kategori/kantor masks TokenActive content when user has no active token
        $this->get(route('jokes.category', ['slug' => 'kantor']))
            ->assertOk()
            ->assertSee('Konten Eksklusif Pemilik Token Aktif')
            ->assertDontSee('Konten eksklusif kantor khusus pemegang token aktif.');
    }

    public function test_category_popular_sort_and_favorites_page_order_by_likes_count(): void
    {
        $receh = Category::query()->where('slug', 'receh')->firstOrFail();
        $cinta = Category::query()->where('slug', 'cinta')->firstOrFail();

        StaticJoke::query()->create([
            'category_id' => $receh->id,
            'slug' => 'receh-biasa',
            'content' => 'Joke receh likes sedikit.',
            'access_level' => AccessLevel::Public,
            'likes_count' => 5,
            'published_at' => now()->subMinute(),
        ]);

        StaticJoke::query()->create([
            'category_id' => $receh->id,
            'slug' => 'receh-viral',
            'content' => 'Joke receh paling populer.',
            'access_level' => AccessLevel::Public,
            'likes_count' => 250,
            'published_at' => now()->subHours(5),
        ]);

        StaticJoke::query()->create([
            'category_id' => $cinta->id,
            'slug' => 'cinta-super-viral',
            'content' => 'Joke cinta terbanyak disukai.',
            'access_level' => AccessLevel::Public,
            'likes_count' => 900,
            'published_at' => now()->subHours(10),
        ]);

        // Homepage shows favorites link and total likes per category
        $this->get('/')
            ->assertOk()
            ->assertSee(route('jokes.favorites'), false)
            ->assertSee('255 suka • 2 jokes');

        // Category popular sort places 250-like joke before 5-like joke
        $this->get(route('jokes.category', ['slug' => 'receh', 'sort' => 'popular']))
            ->assertOk()
            ->assertSeeInOrder([
                'Joke receh paling populer.',
                'Joke receh likes sedikit.',
            ]);

        // /favorit orders across all categories by likes_count DESC
        $this->get(route('jokes.favorites'))
            ->assertOk()
            ->assertSeeInOrder([
                'Joke cinta terbanyak disukai.',
                'Joke receh paling populer.',
                'Joke receh likes sedikit.',
            ]);

        // /jokes displays category selector page with links to each category without burning category quota
        $this->get(route('jokes.index'))
            ->assertOk()
            ->assertSee('Pilih Kategori Jokes')
            ->assertSee('Jokes Receh')
            ->assertSee('Jokes Cinta')
            ->assertSee(route('jokes.category', ['slug' => 'receh']), false)
            ->assertSee(route('jokes.category', ['slug' => 'cinta']), false)
            ->assertSee('Sisa 1/2 kategori gratis hari ini');

        // Re-visiting /jokes keeps the remaining category quota unchanged
        $this->get(route('jokes.index'))
            ->assertOk()
            ->assertSee('Sisa 1/2 kategori gratis hari ini');
    }
}
