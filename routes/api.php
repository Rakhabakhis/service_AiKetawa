<?php

use App\Http\Controllers\Api\AiJokeController;
use App\Http\Controllers\Api\JokeLikeController;
use App\Http\Controllers\Api\PublicContentController;
use App\Http\Controllers\Api\TokenAuthController;
use App\Http\Controllers\Api\WebhookTokenController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['status' => 'ok']));

Route::get('/content/public', [PublicContentController::class, 'index'])
    ->middleware(['global.access']);

Route::get('/content/quizzes/{slug}', [PublicContentController::class, 'quiz'])
    ->middleware(['global.access']);

Route::post('/jokes/{id}/like', [JokeLikeController::class, 'store'])
    ->middleware(['global.access', 'throttle:joke-like']);

Route::post('/token/verify', [TokenAuthController::class, 'verify'])
    ->middleware(['throttle:token-verify', 'turnstile.token']);

Route::get('/token/status', [TokenAuthController::class, 'status'])
    ->middleware(['throttle:token-verify']);

Route::post('/token/logout', [TokenAuthController::class, 'logout']);

Route::post('/ai/generate-joke', [AiJokeController::class, 'generate'])
    ->middleware(['throttle:ai-generate']);

Route::post('/webhooks/token-trigger', [WebhookTokenController::class, 'trigger'])
    ->middleware(['webhook.signed']);
