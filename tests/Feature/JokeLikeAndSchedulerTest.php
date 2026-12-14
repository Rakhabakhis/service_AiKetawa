<?php

namespace Tests\Feature;

use App\DTOs\AiJokeResult;
use App\Enums\AccessLevel;
use App\Enums\TokenStatus;
use App\Models\Category;
use App\Models\StaticJoke;
use App\Services\Ai\Providers\GeminiProvider;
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
        $category = Category::query()->firstOrFail();

        // When missing, mock AI generates one
        $mock = $this->createMock(GeminiProvider::class);
        $mock->method('name')->willReturn('gemini');
        $mock->expects($this->once())
            ->method('generateJoke')
            ->willReturn(new AiJokeResult(
                success: true,
                provider: 'gemini',
                content: 'Dompetku itu kayak bawang, tiap dibuka bikin nangis.',
                latencyMs: 80,
            ));
        $this->app->instance(GeminiProvider::class, $mock);

        $this->artisan('jokes:daily-fallback')->assertSuccessful();
        $this->assertDatabaseHas('static_jokes', [
            'is_daily_featured' => true,
            'content' => 'Dompetku itu kayak bawang, tiap dibuka bikin nangis.',
        ]);

        // Running again on the same day skips AI call ($this->once() guarantees it wasn't called twice)
        $this->artisan('jokes:daily-fallback')->assertSuccessful();
        $this->assertSame(1, StaticJoke::query()->dailyFeatured()->count());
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
}
