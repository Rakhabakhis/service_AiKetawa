<?php

namespace App\Providers;

use App\Http\Middleware\AdminSecurityHeaders;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->configureAdminLivewireUpdateRoute();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureTrustedProxies();
        $this->configureAdminLivewireScriptRoute();
        $this->configureRateLimiters();
    }

    private function configureTrustedProxies(): void
    {
        $trusted = (string) config('aiketawa.trusted_proxies', '127.0.0.1');

        if ($trusted === '*') {
            TrustProxies::at('*');

            return;
        }

        $proxies = array_values(array_filter(array_map('trim', explode(',', $trusted))));
        if ($proxies !== []) {
            TrustProxies::at($proxies);
        }
    }

    private function configureAdminLivewireUpdateRoute(): void
    {
        $adminPath = config('aiketawa.admin_path');

        Livewire::setUpdateRoute(function ($handle) use ($adminPath) {
            return Route::post("/{$adminPath}/livewire/update", $handle)
                ->middleware(['web', AdminSecurityHeaders::class, 'throttle:admin-livewire'])
                ->name('admin.livewire.update');
        });
    }

    private function configureAdminLivewireScriptRoute(): void
    {
        $adminPath = config('aiketawa.admin_path');

        Livewire::setScriptRoute(function ($handle) use ($adminPath) {
            $scriptPath = config('app.debug')
                ? "/{$adminPath}/livewire/livewire.js"
                : "/{$adminPath}/livewire/livewire.min.js";

            return Route::get($scriptPath, $handle)
                ->middleware([AdminSecurityHeaders::class]);
        });
    }

    private function configureRateLimiters(): void
    {
        RateLimiter::for('token-verify', fn (Request $request) => Limit::perMinute(15)->by($request->ip()));
        RateLimiter::for('ai-generate', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('joke-like', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('admin-livewire', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
    }
}
