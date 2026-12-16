<?php

namespace Tests\Feature;

use App\Enums\AccessLevel;
use App\Enums\QuizType;
use App\Filament\Resources\Quizzes\QuizResource;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\User;
use Database\Seeders\SiteSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuizModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SiteSettingSeeder::class);
    }

    public function test_public_quiz_api_and_dynamic_personality_og_meta(): void
    {
        \App\Models\SiteSetting::query()->updateOrCreate(
            ['key' => 'quiz_requires_token'],
            ['value' => '0'],
        );
        app(\App\Services\Content\SiteSettingService::class)->invalidate();

        $quiz = Quiz::query()->create([
            'slug' => 'tipe-jokes-kantoran',
            'title' => 'Tipe Jokes Kamu di Kantor',
            'description' => 'Temukan gaya humor kantoranmu.',
            'quiz_type' => QuizType::Personality,
            'access_level' => AccessLevel::Public,
            'is_published' => true,
            'results_json' => [
                [
                    'key' => 'satir-kantoran',
                    'title' => 'Tipe Jokes Kamu: Satir Kantoran',
                    'description' => 'Sarkas halus di grup Slack.',
                    'punchline' => 'Meetingnya 2 jam, kesimpulannya nanti dibahas lagi.',
                ],
            ],
        ]);

        QuizQuestion::query()->create([
            'quiz_id' => $quiz->id,
            'question_text' => 'Kalau jam 5 sore ada notif meeting mendadak?',
            'options_json' => [
                ['label' => 'Senyum tipis sambil update CV', 'result_key' => 'satir-kantoran', 'weight' => 2],
                ['label' => 'Siap lembur demi KPI', 'result_key' => 'receh', 'weight' => 1],
            ],
            'order_index' => 1,
        ]);

        $this->getJson('/api/content/public')
            ->assertOk()
            ->assertJsonPath('quizzes.0.slug', 'tipe-jokes-kantoran');

        $this->getJson('/api/content/quizzes/tipe-jokes-kantoran')
            ->assertOk()
            ->assertJsonPath('quiz.quiz_type', 'personality')
            ->assertJsonCount(1, 'quiz.questions');

        $this->get('/kuis/tipe-jokes-kantoran?hasil=satir-kantoran')
            ->assertOk()
            ->assertSee('Tipe Jokes Kamu: Satir Kantoran', false)
            ->assertSee('og:url', false);
    }

    public function test_token_active_quiz_requires_active_token_and_never_consumes_ai_quota(): void
    {
        $quiz = Quiz::query()->create([
            'slug' => 'kuis-eksklusif',
            'title' => 'Tebak-Tebakan Eksklusif',
            'quiz_type' => QuizType::Trivia,
            'access_level' => AccessLevel::TokenActive,
            'is_published' => true,
            'results_json' => [],
        ]);

        $this->getJson('/api/content/quizzes/kuis-eksklusif')->assertStatus(401);

        $token = app(\App\Services\Token\TokenService::class)->generate(maxUses: 3);

        $this->withHeader('X-Access-Token', $token->code)
            ->getJson('/api/content/quizzes/kuis-eksklusif')
            ->assertOk()
            ->assertJsonPath('quiz.slug', 'kuis-eksklusif');

        $this->withHeader('X-Access-Token', $token->code)
            ->get('/kuis/kuis-eksklusif')
            ->assertOk()
            ->assertSee('Tebak-Tebakan Eksklusif');

        // Playing or fetching token_active quiz must NOT consume AI quota
        $this->assertSame(0, $token->fresh()->used_count);
    }

    public function test_unpublished_quiz_returns_404_and_filament_quiz_pages_render(): void
    {
        Quiz::query()->create([
            'slug' => 'draft-kuis',
            'title' => 'Draft Kuis',
            'quiz_type' => QuizType::Trivia,
            'access_level' => AccessLevel::Public,
            'is_published' => false,
            'results_json' => [],
        ]);

        $this->getJson('/api/content/quizzes/draft-kuis')->assertNotFound();
        $this->get('/kuis/draft-kuis')->assertNotFound();

        $admin = User::factory()->create([
            'app_authentication_secret' => 'TESTSECRETKEY12345',
        ]);
        $this->actingAs($admin);

        $this->get(QuizResource::getUrl('index'))->assertOk();
        $this->get(QuizResource::getUrl('create'))->assertOk();
    }

    public function test_public_pages_and_cache_service_work_with_redis_and_serializable_classes_false(): void
    {
        config(['cache.default' => 'redis']);
        \Illuminate\Support\Facades\Cache::store('redis')->flush();

        $this->seed(\Database\Seeders\CategorySeeder::class);

        $quiz = Quiz::query()->create([
            'slug' => 'kuis-redis-test',
            'title' => 'Kuis Redis Test',
            'quiz_type' => QuizType::Trivia,
            'access_level' => AccessLevel::Public,
            'is_published' => true,
            'results_json' => [],
        ]);

        // Warm Redis cache, then read again on second request (hits Redis unserialize!)
        $this->get('/')->assertOk()->assertSee('Kuis Redis Test');
        $this->get('/')->assertOk()->assertSee('Kuis Redis Test');
        $this->get('/kuis/kuis-redis-test')->assertOk()->assertSee('Kuis Redis Test');
        $this->get('/kuis/kuis-redis-test')->assertOk()->assertSee('Kuis Redis Test');

        \Illuminate\Support\Facades\Cache::store('redis')->flush();
    }
}
