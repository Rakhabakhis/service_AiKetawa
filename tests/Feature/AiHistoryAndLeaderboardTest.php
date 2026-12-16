<?php

namespace Tests\Feature;

use App\DTOs\AiJokeResult;
use App\Enums\AccessLevel;
use App\Enums\QuizType;
use App\Enums\SourceTrigger;
use App\Filament\Resources\LeaderboardScores\Pages\ListLeaderboardScores;
use App\Models\LeaderboardScore;
use App\Models\Quiz;
use App\Models\User;
use App\Services\Ai\AiGenerationHistoryService;
use App\Services\Ai\Providers\GeminiProvider;
use App\Services\Leaderboard\LeaderboardService;
use App\Services\Token\TokenService;
use App\Services\Vas\VasTriggerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class AiHistoryAndLeaderboardTest extends TestCase
{
    use RefreshDatabase;

    private function mockGeminiSuccess(string $joke): void
    {
        $mock = $this->createMock(GeminiProvider::class);
        $mock->method('name')->willReturn('gemini');
        $mock->method('generateJoke')->willReturn(new AiJokeResult(
            success: true,
            provider: 'gemini',
            content: $joke,
            latencyMs: 95,
        ));
        $this->app->instance(GeminiProvider::class, $mock);
    }

    public function test_ai_history_is_persisted_and_shared_across_multiple_tokens_of_same_subscriber(): void
    {
        Queue::fake();

        $vas = app(VasTriggerService::class);
        $subscriber = $vas->normalizeSubscriberIdentity('081234567890');
        $this->assertNotNull($subscriber);

        $tokenService = app(TokenService::class);
        $tokenA = $tokenService->generate(
            maxUses: 3,
            sourceTrigger: SourceTrigger::Dcb,
            subscriberHash: $subscriber['hash'],
            subscriberLabel: $subscriber['label'],
        );
        $tokenB = $tokenService->generate(
            maxUses: 3,
            sourceTrigger: SourceTrigger::Promo,
            subscriberHash: $subscriber['hash'],
            subscriberLabel: $subscriber['label'],
        );

        $this->mockGeminiSuccess('Joke pertama dari Token A');
        $resA = $this->withHeader('X-Access-Token', $tokenA->code)
            ->postJson('/api/ai/generate-joke', [
                'prompt' => 'jokes ngopi pagi',
                'category' => 'Receh',
            ]);
        $resA->assertOk()
            ->assertJsonCount(1, 'ai_history')
            ->assertJsonPath('ai_history.0.joke', 'Joke pertama dari Token A')
            ->assertJsonPath('leaderboard_summary.total_points', 60); // 25 + 25 (2 tokens) + 10 (1 AI joke)

        // Switching to Token B (same MSISDN subscriber_hash) still exposes Token A history!
        $verifyB = $this->postJson('/api/token/verify', [
            'token_code' => $tokenB->code,
        ]);
        $verifyB->assertOk()
            ->assertJsonCount(1, 'ai_history')
            ->assertJsonPath('ai_history.0.token_code', $tokenA->code)
            ->assertJsonPath('leaderboard_summary.total_points', 60);

        $this->mockGeminiSuccess('Joke kedua dari Token B');
        $resB = $this->withHeader('X-Access-Token', $tokenB->code)
            ->postJson('/api/ai/generate-joke', [
                'prompt' => 'jokes deadline kantor',
                'category' => 'Kantor',
            ]);
        $resB->assertOk()
            ->assertJsonCount(2, 'ai_history')
            ->assertJsonPath('ai_history.0.joke', 'Joke kedua dari Token B')
            ->assertJsonPath('ai_history.1.joke', 'Joke pertama dari Token A')
            ->assertJsonPath('leaderboard_summary.total_points', 70)
            ->assertJsonPath('leaderboard_summary.ai_prompts_count', 2)
            ->assertJsonPath('leaderboard_summary.tokens_activated_count', 2);

        $historyEndpoint = $this->withHeader('X-Access-Token', $tokenB->code)
            ->getJson('/api/ai/history');
        $historyEndpoint->assertOk()
            ->assertJsonPath('authenticated', true)
            ->assertJsonCount(2, 'history');
    }

    public function test_anonymous_token_history_falls_back_to_token_id_and_is_isolated(): void
    {
        Queue::fake();

        $tokenService = app(TokenService::class);
        $anon1 = $tokenService->generate(maxUses: 3);
        $anon2 = $tokenService->generate(maxUses: 3);

        $this->mockGeminiSuccess('Joke anonim 1');
        $this->withHeader('X-Access-Token', $anon1->code)
            ->postJson('/api/ai/generate-joke', [
                'prompt' => 'jokes hujan',
                'category' => 'Receh',
            ])
            ->assertOk()
            ->assertJsonPath('leaderboard_summary', null);

        $this->assertCount(1, app(AiGenerationHistoryService::class)->list($anon1));
        $this->assertCount(0, app(AiGenerationHistoryService::class)->list($anon2));
        $this->assertSame(0, LeaderboardScore::query()->count());
    }

    public function test_leaderboard_ranks_subscribers_without_exposing_hash_and_dedupes_quiz_points(): void
    {
        Queue::fake();

        $vas = app(VasTriggerService::class);
        $sub1 = $vas->normalizeSubscriberIdentity('081211112222');
        $sub2 = $vas->normalizeSubscriberIdentity('081299998888');
        $this->assertNotNull($sub1);
        $this->assertNotNull($sub2);

        $tokenService = app(TokenService::class);
        $token1 = $tokenService->generate(
            maxUses: 5,
            sourceTrigger: SourceTrigger::Dcb,
            subscriberHash: $sub1['hash'],
            subscriberLabel: $sub1['label'],
        );
        $token2 = $tokenService->generate(
            maxUses: 5,
            sourceTrigger: SourceTrigger::Dcb,
            subscriberHash: $sub2['hash'],
            subscriberLabel: $sub2['label'],
        );

        // Give sub2 an AI joke (+10 -> 35) so sub2 > sub1 (25)
        $this->mockGeminiSuccess('Gaji cuma numpang lewat');
        $this->withHeader('X-Access-Token', $token2->code)
            ->postJson('/api/ai/generate-joke', ['prompt' => 'jokes gajian'])
            ->assertOk();

        // Create published quiz
        $quiz = Quiz::query()->create([
            'slug' => 'kuis-receh-kilat',
            'title' => 'Kuis Receh Kilat',
            'quiz_type' => QuizType::Trivia,
            'results_json' => [],
            'access_level' => AccessLevel::Public,
            'is_published' => true,
        ]);

        // Sub1 completes quiz (+15 -> 40, passes sub2!)
        $quizRes1 = $this->withHeader('X-Access-Token', $token1->code)
            ->postJson("/api/quizzes/{$quiz->slug}/complete");
        $quizRes1->assertOk()
            ->assertJsonPath('awarded', true)
            ->assertJsonPath('points', 15)
            ->assertJsonPath('leaderboard_summary.total_points', 40)
            ->assertJsonPath('leaderboard_summary.rank', 1);

        // Replaying same quiz same day does NOT award duplicate points
        $quizResReplay = $this->withHeader('X-Access-Token', $token1->code)
            ->postJson("/api/quizzes/{$quiz->slug}/complete");
        $quizResReplay->assertOk()
            ->assertJsonPath('awarded', false)
            ->assertJsonPath('reason', 'already_claimed_today');

        // Public leaderboard hides subscriber_hash & subscriber_label, exposing safe nicknames instead
        $leaderboardService = app(LeaderboardService::class);
        $expectedNick1 = $leaderboardService->defaultNickname($sub1['hash']);
        $expectedNick2 = $leaderboardService->defaultNickname($sub2['hash']);

        $board = $this->withHeader('X-Access-Token', $token1->code)
            ->getJson('/api/leaderboard');
        $board->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('my_rank.rank', 1)
            ->assertJsonPath('my_rank.display_name', $expectedNick1)
            ->assertJsonPath('entries.0.display_name', $expectedNick1)
            ->assertJsonPath('entries.0.total_points', 40)
            ->assertJsonPath('entries.0.is_me', true)
            ->assertJsonPath('entries.1.display_name', $expectedNick2)
            ->assertJsonPath('entries.1.total_points', 35)
            ->assertJsonPath('entries.1.is_me', false);

        $json = $board->json();
        $this->assertArrayNotHasKey('subscriber_hash', $json['entries'][0]);
        $this->assertArrayNotHasKey('subscriber_label', $json['entries'][0]);
        $this->assertArrayNotHasKey('subscriber_hash', $json['my_rank']);
        $this->assertArrayNotHasKey('subscriber_label', $json['my_rank']);

        // Nickname update rejects phone-number-like strings and accepts clean nicknames
        $this->withHeader('X-Access-Token', $token1->code)
            ->postJson('/api/leaderboard/nickname', ['display_name' => '08123456789'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_nickname');

        $this->withHeader('X-Access-Token', $token1->code)
            ->postJson('/api/leaderboard/nickname', ['display_name' => 'Raja Ketawa'])
            ->assertOk()
            ->assertJsonPath('display_name', 'Raja Ketawa')
            ->assertJsonPath('leaderboard_summary.display_name', 'Raja Ketawa');

        $this->getJson('/api/leaderboard')
            ->assertOk()
            ->assertJsonPath('entries.0.display_name', 'Raja Ketawa');
    }

    public function test_blocked_ai_prompt_does_not_record_history_or_leaderboard_points(): void
    {
        $vas = app(VasTriggerService::class);
        $sub = $vas->normalizeSubscriberIdentity('081233334444');
        $this->assertNotNull($sub);

        $token = app(TokenService::class)->generate(
            maxUses: 3,
            sourceTrigger: SourceTrigger::Dcb,
            subscriberHash: $sub['hash'],
            subscriberLabel: $sub['label'],
        );

        $res = $this->withHeader('X-Access-Token', $token->code)
            ->postJson('/api/ai/generate-joke', [
                'prompt' => 'jokes judi online slot gacor',
            ]);
        $res->assertStatus(422)->assertJsonPath('code', 'blocked_input');

        $this->assertCount(0, app(AiGenerationHistoryService::class)->list($token));
        $summary = app(LeaderboardService::class)->getSubscriberSummary($sub['hash']);
        $this->assertSame(25, $summary['total_points']); // Only initial token activation points
        $this->assertSame(0, $summary['ai_prompts_count']);
    }

    public function test_admin_leaderboard_page_renders_for_authenticated_admin(): void
    {
        $admin = User::factory()->create();
        $vas = app(VasTriggerService::class);
        $sub = $vas->normalizeSubscriberIdentity('081277776666');
        $this->assertNotNull($sub);

        app(LeaderboardService::class)->awardPoints(
            subscriberHash: $sub['hash'],
            subscriberLabel: $sub['label'],
            points: 50,
            aiPromptsDelta: 2,
            tokensActivatedDelta: 1,
        );

        $this->actingAs($admin);

        Livewire::test(ListLeaderboardScores::class)
            ->assertOk()
            ->assertSee($sub['label']);
    }
}
