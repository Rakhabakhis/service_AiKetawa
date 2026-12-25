<?php

namespace Tests\Feature;

use App\DTOs\AiJokeResult;
use App\Enums\AccessLevel;
use App\Enums\QuizType;
use App\Enums\SourceTrigger;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\SiteSetting;
use App\Services\Ai\Providers\GeminiProvider;
use App\Services\Content\DailyQuizChallengeGeneratorService;
use App\Services\Content\SiteSettingService;
use App\Services\Token\TokenService;
use App\Services\Vas\VasTriggerService;
use Database\Seeders\SiteSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuizChallengeAndAutoGeneratorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SiteSettingSeeder::class);
    }

    private function createTriviaPackage(string $slug, string $title, int $questionCount = 10): array
    {
        $quiz = Quiz::query()->create([
            'slug' => $slug,
            'title' => $title,
            'theme' => 'Pengetahuan Umum',
            'quiz_type' => QuizType::Trivia,
            'points_per_correct' => 1,
            'access_level' => AccessLevel::TokenActive,
            'is_published' => true,
            'results_json' => [],
        ]);

        $questions = [];
        for ($i = 1; $i <= $questionCount; $i++) {
            $questions[] = QuizQuestion::query()->create([
                'quiz_id' => $quiz->id,
                'question_text' => "Pertanyaan ke-{$i} untuk {$title}?",
                'options_json' => [
                    ['label' => "Benar {$i}", 'is_correct' => true],
                    ['label' => "Salah A {$i}", 'is_correct' => false],
                    ['label' => "Salah B {$i}", 'is_correct' => false],
                    ['label' => "Salah C {$i}", 'is_correct' => false],
                ],
                'order_index' => $i,
            ]);
        }

        return [$quiz, $questions];
    }

    public function test_answer_keys_are_stripped_and_server_grades_one_point_per_correct_answer_across_packages(): void
    {
        $sub = app(VasTriggerService::class)->normalizeSubscriberIdentity('081288887777');
        $this->assertNotNull($sub);

        $token = app(TokenService::class)->generate(
            maxUses: 3,
            sourceTrigger: SourceTrigger::Dcb,
            subscriberHash: $sub['hash'],
            subscriberLabel: $sub['label'],
        );

        [$quiz1, $q1] = $this->createTriviaPackage('challenge-1-umum', 'Challenge #1: Pengetahuan Umum', 10);
        [$quiz2, $q2] = $this->createTriviaPackage('challenge-2-sains', 'Challenge #2: Sains Populer', 5);

        // API & Blade must NOT expose `is_correct` before submission
        $apiQuiz = $this->withHeader('X-Access-Token', $token->code)
            ->getJson("/api/content/quizzes/{$quiz1->slug}")
            ->assertOk();
        $this->assertArrayNotHasKey('is_correct', $apiQuiz->json('quiz.questions.0.options_json.0'));

        $this->withHeader('X-Access-Token', $token->code)
            ->get("/kuis/{$quiz1->slug}")
            ->assertOk()
            ->assertDontSee('"is_correct":true', false)
            ->assertDontSee('\\u0022is_correct\\u0022', false);

        // Submit 8 correct and 2 wrong for Challenge #1 -> +8 points
        $answers1 = [];
        foreach ($q1 as $idx => $question) {
            $answers1[$question->id] = $idx < 8 ? 0 : 1;
        }

        $submit1 = $this->withHeader('X-Access-Token', $token->code)
            ->postJson("/api/quizzes/{$quiz1->slug}/submit", ['answers' => $answers1]);
        $submit1->assertOk()
            ->assertJsonPath('correct_count', 8)
            ->assertJsonPath('total_questions', 10)
            ->assertJsonPath('points_awarded', 8)
            ->assertJsonPath('score_text', '8/10')
            ->assertJsonPath('already_completed', false)
            ->assertJsonCount(10, 'review')
            ->assertJsonPath('leaderboard_summary.total_points', 33); // 25 token + 8 quiz

        // Replaying Challenge #1 must NOT double-award points
        $replay1 = $this->withHeader('X-Access-Token', $token->code)
            ->postJson("/api/quizzes/{$quiz1->slug}/submit", ['answers' => $answers1]);
        $replay1->assertOk()
            ->assertJsonPath('already_completed', true)
            ->assertJsonPath('points_awarded', 0)
            ->assertJsonPath('previous_points', 8)
            ->assertJsonPath('leaderboard_summary.total_points', 33);

        // Subscriber CAN play Challenge #2 on the same day and earn +4 points (4/5 correct)
        $answers2 = [];
        foreach ($q2 as $idx => $question) {
            $answers2[$question->id] = $idx < 4 ? 0 : 2;
        }

        $submit2 = $this->withHeader('X-Access-Token', $token->code)
            ->postJson("/api/quizzes/{$quiz2->slug}/submit", ['answers' => $answers2]);
        $submit2->assertOk()
            ->assertJsonPath('correct_count', 4)
            ->assertJsonPath('points_awarded', 4)
            ->assertJsonPath('already_completed', false)
            ->assertJsonPath('leaderboard_summary.total_points', 37)
            ->assertJsonPath('leaderboard_summary.quizzes_completed_count', 2);

        // Catalog page shows both packages and completion progress
        $this->withHeader('X-Access-Token', $token->code)
            ->get('/kuis')
            ->assertOk()
            ->assertSee('Challenge #1: Pengetahuan Umum')
            ->assertSee('Challenge #2: Sains Populer')
            ->assertSee('2 / 2 Paket Selesai');
    }

    public function test_daily_quiz_generator_creates_ten_questions_and_respects_auto_publish_vs_draft_mode(): void
    {
        $questionsPayload = [];
        $shortCorrectAnswers = ['Yen', '4', 'Mars', 'Kayu', 'Asia', 'Soekarno', '1945', 'Batik', 'Rp', 'Nol'];
        for ($i = 1; $i <= 10; $i++) {
            $questionsPayload[] = [
                'question' => "Pertanyaan singkat ke-{$i}?",
                'options' => [
                    ['label' => $shortCorrectAnswers[$i - 1], 'is_correct' => true],
                    ['label' => "Salah A{$i}", 'is_correct' => false],
                    ['label' => "Salah B{$i}", 'is_correct' => false],
                    ['label' => "Salah C{$i}", 'is_correct' => false],
                ],
            ];
        }

        $mockJson = json_encode([
            'title' => 'Challenge Harian #1: Pengetahuan Umum',
            'theme' => 'Pengetahuan Umum',
            'description' => 'Tantangan 10 soal pengetahuan umum hari ini!',
            'questions' => $questionsPayload,
        ], JSON_UNESCAPED_UNICODE);

        $mock = $this->createMock(GeminiProvider::class);
        $mock->method('name')->willReturn('gemini');
        $mock->method('generateJoke')->willReturn(new AiJokeResult(
            success: true,
            provider: 'gemini',
            content: $mockJson,
            latencyMs: 320,
        ));
        $this->app->instance(GeminiProvider::class, $mock);

        // 1. Auto-publish mode creates published 10-question package
        $res1 = app(DailyQuizChallengeGeneratorService::class)->generateForToday();
        $this->assertFalse($res1['disabled']);
        $this->assertFalse($res1['skipped']);
        $this->assertSame(10, $res1['questions_count']);

        $quiz1 = Quiz::query()->findOrFail($res1['quiz_id']);
        $this->assertTrue($quiz1->is_published);
        $this->assertTrue($quiz1->is_auto_generated);
        $this->assertSame(10, $quiz1->questions()->count());

        // 2. Second run on the same day skips idempotently
        $resSkipped = app(DailyQuizChallengeGeneratorService::class)->generateForToday();
        $this->assertTrue($resSkipped['skipped']);

        // 3. Draft review mode creates unpublished package needing admin approval
        SiteSetting::query()->updateOrCreate(
            ['key' => 'auto_daily_quiz_publish_mode'],
            ['value' => 'draft_review'],
        );
        app(SiteSettingService::class)->invalidate();

        $resDraft = app(DailyQuizChallengeGeneratorService::class)->generateForToday(forceAdditional: true);
        $quizDraft = Quiz::query()->findOrFail($resDraft['quiz_id']);
        $this->assertFalse($quizDraft->is_published);
        $this->assertSame(10, $quizDraft->questions()->count());
    }

    public function test_homepage_quiz_hook_is_cms_configurable_and_routes_to_quiz_catalog(): void
    {
        $this->createTriviaPackage('pkg-1', 'Paket Pertama', 5);
        $this->createTriviaPackage('pkg-2', 'Paket Kedua', 5);
        $this->createTriviaPackage('pkg-3', 'Paket Ketiga', 5);

        // Default preview count is 2 -> shows 2 teaser cards (not all 3) and CTA to /kuis
        $this->get('/')
            ->assertOk()
            ->assertSee('Paket Pertama')
            ->assertSee('Paket Kedua')
            ->assertDontSee('Paket Ketiga')
            ->assertSee('Lihat Semua Paket Challenge Kuis (3)');

        // Switch CMS to 0 preview (hook-only) and custom CTA title
        SiteSetting::query()->updateOrCreate(['key' => 'home_quiz_preview_count'], ['value' => '0']);
        SiteSetting::query()->updateOrCreate(['key' => 'home_quiz_hook_title'], ['value' => 'Ayo Ikut Challenge Mingguan!']);
        SiteSetting::query()->updateOrCreate(['key' => 'home_quiz_hook_cta_label'], ['value' => 'Masuk Halaman Kuis']);
        app(SiteSettingService::class)->invalidate();

        $this->get('/')
            ->assertOk()
            ->assertSee('Ayo Ikut Challenge Mingguan!')
            ->assertSee('Masuk Halaman Kuis (3)')
            ->assertDontSee('Paket Pertama')
            ->assertDontSee('Paket Kedua');

        // Disable section completely
        SiteSetting::query()->updateOrCreate(['key' => 'home_quiz_hook_enabled'], ['value' => '0']);
        app(SiteSettingService::class)->invalidate();

        $this->get('/')
            ->assertOk()
            ->assertDontSee('Ayo Ikut Challenge Mingguan!');

        // Quiz play page provides clean back link to /kuis catalog
        $this->get('/kuis/pkg-1')
            ->assertOk()
            ->assertSee('Daftar Paket Kuis')
            ->assertSee(route('quizzes.index'), false);
    }
}
