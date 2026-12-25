<?php

use App\Http\Controllers\Api\AiJokeController;
use App\Http\Controllers\Api\JokeLikeController;
use App\Http\Controllers\Api\LeaderboardController;
use App\Http\Controllers\Api\PublicContentController;
use App\Http\Controllers\Api\TokenAuthController;
use App\Http\Controllers\Api\WebhookTokenController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['status' => 'ok']));

Route::get('/content/public', [PublicContentController::class, 'index'])
    ->middleware(['global.access']);

Route::post('/public/jokes/{id}/unlock', [PublicContentController::class, 'unlockPublicJoke'])
    ->middleware(['global.access', 'throttle:joke-like']);

Route::post('/public/categories/{slug}/unlock', [PublicContentController::class, 'unlockPublicCategory'])
    ->middleware(['global.access', 'throttle:joke-like']);

Route::get('/content/quizzes/{slug}', [PublicContentController::class, 'quiz'])
    ->middleware(['global.access']);

Route::get('/leaderboard', [LeaderboardController::class, 'index'])
    ->middleware(['global.access']);

Route::post('/leaderboard/nickname', [LeaderboardController::class, 'updateNickname'])
    ->middleware(['global.access', 'throttle:token-verify']);

Route::post('/quizzes/{slug}/submit', [LeaderboardController::class, 'submitQuiz'])
    ->middleware(['global.access', 'throttle:joke-like']);

Route::post('/quizzes/{slug}/complete', [LeaderboardController::class, 'completeQuiz'])
    ->middleware(['global.access', 'throttle:joke-like']);

Route::post('/jokes/{id}/like', [JokeLikeController::class, 'store'])
    ->middleware(['global.access', 'throttle:joke-like']);

Route::post('/token/verify', [TokenAuthController::class, 'verify'])
    ->middleware(['throttle:token-verify', 'turnstile.token']);

Route::get('/token/status', [TokenAuthController::class, 'status'])
    ->middleware(['throttle:token-verify']);

Route::post('/token/logout', [TokenAuthController::class, 'logout']);

Route::get('/ai/history', [AiJokeController::class, 'history'])
    ->middleware(['throttle:token-verify']);

Route::post('/ai/generate-joke', [AiJokeController::class, 'generate'])
    ->middleware(['throttle:ai-generate']);

Route::post('/webhooks/token-trigger', [WebhookTokenController::class, 'trigger'])
    ->middleware(['webhook.signed']);

Route::post('/vas/ping', [WebhookTokenController::class, 'ping'])
    ->middleware(['webhook.signed']);

Route::post('/vas/trigger', [WebhookTokenController::class, 'vasTrigger'])
    ->middleware(['webhook.signed']);
