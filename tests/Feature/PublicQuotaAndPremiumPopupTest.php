<?php

namespace Tests\Feature;

use App\Enums\AccessLevel;
use App\Enums\QuizType;
use App\Models\Category;
use App\Models\Quiz;
use App\Models\SiteSetting;
use App\Models\StaticJoke;
use App\Services\Content\SiteSettingService;
use App\Services\Token\TokenService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SiteSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicQuotaAndPremiumPopupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CategorySeeder::class, SiteSettingSeeder::class]);
    }

    public function test_public_visitors_are_limited_to_cms_configured_joke_clicks_while_token_users_are_unlimited(): void
    {
        $category = Category::query()->firstOrFail();

        $joke1 = StaticJoke::query()->create([
            'category_id' => $category->id,
            'slug' => 'pub-limit-1',
            'content' => 'Jokes publik pertama untuk diuji.',
            'access_level' => AccessLevel::Public,
            'published_at' => now()->subMinutes(5),
        ]);
        $joke2 = StaticJoke::query()->create([
            'category_id' => $category->id,
            'slug' => 'pub-limit-2',
            'content' => 'Jokes publik kedua untuk diuji.',
            'access_level' => AccessLevel::Public,
            'published_at' => now()->subMinutes(4),
        ]);
        $joke3 = StaticJoke::query()->create([
            'category_id' => $category->id,
            'slug' => 'pub-limit-3',
            'content' => 'Jokes publik ketiga harus diblokir.',
            'access_level' => AccessLevel::Public,
            'published_at' => now()->subMinutes(3),
        ]);

        // 1st click succeeds
        $this->postJson("/api/public/jokes/{$joke1->id}/unlock")
            ->assertOk()
            ->assertJsonPath('allowed', true)
            ->assertJsonPath('quota.used', 1)
            ->assertJsonPath('quota.remaining', 1);

        // Re-opening 1st joke in unique_jokes mode does NOT consume 2nd slot
        $this->postJson("/api/public/jokes/{$joke1->id}/unlock")
            ->assertOk()
            ->assertJsonPath('quota.used', 1)
            ->assertJsonPath('quota.remaining', 1);

        // 2nd unique joke succeeds (remaining becomes 0)
        $this->postJson("/api/public/jokes/{$joke2->id}/unlock")
            ->assertOk()
            ->assertJsonPath('quota.used', 2)
            ->assertJsonPath('quota.remaining', 0);

        // 3rd unique joke is rejected (403) and detail page renders locked paywall
        $this->postJson("/api/public/jokes/{$joke3->id}/unlock")
            ->assertStatus(403)
            ->assertJsonPath('code', 'public_joke_limit_reached');

        $this->get("/jokes/{$joke3->slug}")
            ->assertOk()
            ->assertSee('Kuota Baca Gratis Kamu Sudah Habis')
            ->assertDontSee('Jokes publik ketiga harus diblokir.');

        // With active token, all jokes are unlimited
        $token = app(TokenService::class)->generate(maxUses: 3);

        $this->withHeader('X-Access-Token', $token->code)
            ->postJson("/api/public/jokes/{$joke3->id}/unlock")
            ->assertOk()
            ->assertJsonPath('joke.content', 'Jokes publik ketiga harus diblokir.');

        $this->withHeader('X-Access-Token', $token->code)
            ->get("/jokes/{$joke3->slug}")
            ->assertOk()
            ->assertSee('Jokes publik ketiga harus diblokir.');
    }

    public function test_every_click_mode_counts_reopened_jokes_when_configured_in_cms(): void
    {
        SiteSetting::query()->updateOrCreate(['key' => 'public_joke_count_mode'], ['value' => 'every_click']);
        SiteSetting::query()->updateOrCreate(['key' => 'public_joke_click_limit'], ['value' => '2']);
        app(SiteSettingService::class)->invalidate();

        $category = Category::query()->firstOrFail();
        $joke = StaticJoke::query()->create([
            'category_id' => $category->id,
            'slug' => 'every-click-joke',
            'content' => 'Setiap klik dihitung.',
            'access_level' => AccessLevel::Public,
            'published_at' => now()->subMinute(),
        ]);

        $this->postJson("/api/public/jokes/{$joke->id}/unlock")->assertOk()->assertJsonPath('quota.remaining', 1);
        $this->postJson("/api/public/jokes/{$joke->id}/unlock")->assertOk()->assertJsonPath('quota.remaining', 0);
        $this->postJson("/api/public/jokes/{$joke->id}/unlock")
            ->assertStatus(403)
            ->assertJsonPath('code', 'public_joke_limit_reached');
    }

    public function test_quizzes_are_locked_for_public_visitors_when_quiz_requires_token_is_enabled(): void
    {
        $quiz = Quiz::query()->create([
            'slug' => 'kuis-wajib-token',
            'title' => 'Kuis Wajib Token',
            'quiz_type' => QuizType::Trivia,
            'access_level' => AccessLevel::Public,
            'is_published' => true,
            'results_json' => [],
        ]);

        // Public visitor blocked from playing quiz or claiming points
        $this->getJson("/api/content/quizzes/{$quiz->slug}")
            ->assertStatus(401)
            ->assertJsonPath('code', 'token_required');

        $this->postJson("/api/quizzes/{$quiz->slug}/complete")
            ->assertStatus(401)
            ->assertJsonPath('code', 'token_required');

        $this->get("/kuis/{$quiz->slug}")
            ->assertOk()
            ->assertSee('Aktifkan Paket Premium')
            ->assertSee('Masukkan Kode Token');
    }

    public function test_homepage_renders_cms_premium_popup_and_public_leaderboard(): void
    {
        SiteSetting::query()->updateOrCreate(['key' => 'premium_popup_price'], ['value' => 'Rp2.000']);
        SiteSetting::query()->updateOrCreate(['key' => 'premium_popup_cta_label'], ['value' => 'Aktifkan Sekarang']);
        SiteSetting::query()->updateOrCreate(['key' => 'entry_popup_strict'], ['value' => '1']);
        app(SiteSettingService::class)->invalidate();

        $this->get('/')
            ->assertOk()
            ->assertSee('Fitur Premium')
            ->assertSee('Rp2.000')
            ->assertSee('Aktifkan Sekarang')
            ->assertSee('Leaderboard Sobat Ketawa')
            ->assertSee('\\u0022strict\\u0022:true', false);
    }

    public function test_public_visitors_are_limited_to_cms_configured_two_categories(): void
    {
        $categories = Category::query()->orderBy('sort_order')->take(3)->get();
        $this->assertCount(3, $categories);

        // 1st category succeeds
        $this->postJson("/api/public/categories/{$categories[0]->slug}/unlock")
            ->assertOk()
            ->assertJsonPath('allowed', true)
            ->assertJsonPath('category_quota.used', 1)
            ->assertJsonPath('category_quota.remaining', 1);

        // 2nd category succeeds
        $this->postJson("/api/public/categories/{$categories[1]->slug}/unlock")
            ->assertOk()
            ->assertJsonPath('allowed', true)
            ->assertJsonPath('category_quota.used', 2)
            ->assertJsonPath('category_quota.remaining', 0);

        // Re-visiting 1st category does NOT block or consume another slot
        $this->postJson("/api/public/categories/{$categories[0]->slug}/unlock")
            ->assertOk()
            ->assertJsonPath('category_quota.used', 2);

        // 3rd category is blocked on both API and web category page
        $this->postJson("/api/public/categories/{$categories[2]->slug}/unlock")
            ->assertStatus(403)
            ->assertJsonPath('code', 'public_category_limit_reached');

        $this->get("/kategori/{$categories[2]->slug}")
            ->assertOk()
            ->assertSee('Batas Kategori Gratis Tercapai');
    }

    public function test_non_expired_exhausted_token_keeps_unlimited_content_and_quiz_access_until_expiry(): void
    {
        $tokenService = app(TokenService::class);
        $token = $tokenService->generate(maxUses: 1, expiresAt: now()->addDays(2));
        $tokenService->reserveQuota($token->code);

        $this->assertSame(\App\Enums\TokenStatus::Exhausted, $token->fresh()->status);

        $categories = Category::query()->orderBy('sort_order')->take(3)->get();
        $joke = StaticJoke::query()->create([
            'category_id' => $categories[0]->id,
            'slug' => 'eksklusif-tetap-buka',
            'content' => 'Konten tetap terbuka selama token belum kedaluwarsa.',
            'access_level' => AccessLevel::TokenActive,
            'published_at' => now()->subMinute(),
        ]);

        $quiz = Quiz::query()->create([
            'slug' => 'kuis-exhausted-valid',
            'title' => 'Kuis Tetap Buka',
            'quiz_type' => QuizType::Trivia,
            'access_level' => AccessLevel::TokenActive,
            'is_published' => true,
            'results_json' => [],
        ]);

        // AI generation is blocked because 0/1 AI quota remains
        $this->withHeader('X-Access-Token', $token->code)
            ->postJson('/api/ai/generate-joke', ['prompt' => 'jokes lembur'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'exhausted');

        // Yet content jokes, all 3 categories, and quiz remain unlocked while not expired
        $this->withHeader('X-Access-Token', $token->code)
            ->get("/jokes/{$joke->slug}")
            ->assertOk()
            ->assertSee('Konten tetap terbuka selama token belum kedaluwarsa.');

        $this->withHeader('X-Access-Token', $token->code)
            ->postJson("/api/public/categories/{$categories[2]->slug}/unlock")
            ->assertOk()
            ->assertJsonPath('allowed', true);

        $this->withHeader('X-Access-Token', $token->code)
            ->getJson("/api/content/quizzes/{$quiz->slug}")
            ->assertOk();

        // Once expires_at passes, access ends immediately
        \App\Models\Token::query()->whereKey($token->id)->update(['expires_at' => now()->subMinute()]);

        $this->withHeader('X-Access-Token', $token->code)
            ->getJson("/api/content/quizzes/{$quiz->slug}")
            ->assertStatus(401);
    }
}
