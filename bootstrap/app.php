<?php

use App\Http\Middleware\EnsureActiveToken;
use App\Http\Middleware\EnsureGlobalAccessMode;
use App\Http\Middleware\PreventEdgeHtmlCaching;
use App\Http\Middleware\ResolveCloudflareIp;
use App\Http\Middleware\VerifyTurnstile;
use App\Http\Middleware\VerifyWebhookSignature;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(ResolveCloudflareIp::class);

        $middleware->web(append: [
            PreventEdgeHtmlCaching::class,
        ]);

        // Allow encrypted HttpOnly token cookies on first-party /api/* endpoints.
        $middleware->api(prepend: [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
        ]);

        $middleware->alias([
            'global.access' => EnsureGlobalAccessMode::class,
            'token.active' => EnsureActiveToken::class,
            'turnstile.token' => VerifyTurnstile::class,
            'webhook.signed' => VerifyWebhookSignature::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
