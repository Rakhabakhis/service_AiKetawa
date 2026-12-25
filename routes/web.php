<?php

use App\Http\Controllers\Web\JokePageController;
use App\Http\Controllers\Web\LandingController;
use App\Http\Controllers\Web\QuizPageController;
use App\Http\Controllers\Web\TokenGateController;
use Illuminate\Support\Facades\Route;

Route::get('/', [LandingController::class, 'index'])
    ->middleware(['global.access'])
    ->name('home');

Route::get('/jokes', [JokePageController::class, 'index'])
    ->middleware(['global.access'])
    ->name('jokes.index');

Route::get('/jokes/{slug}', [JokePageController::class, 'show'])
    ->middleware(['global.access'])
    ->name('jokes.show');

Route::get('/kategori/{slug}', [JokePageController::class, 'category'])
    ->middleware(['global.access'])
    ->name('jokes.category');

Route::get('/favorit', [JokePageController::class, 'favorites'])
    ->middleware(['global.access'])
    ->name('jokes.favorites');

Route::get('/kuis', [QuizPageController::class, 'index'])
    ->middleware(['global.access'])
    ->name('quizzes.index');

Route::get('/kuis/{slug}', [QuizPageController::class, 'play'])
    ->middleware(['global.access'])
    ->name('quizzes.play');

Route::get('/faq', [LandingController::class, 'faq'])->name('faq');
Route::get('/token-gate', [TokenGateController::class, 'show'])->name('token.gate');

// Trap standard admin routes and return 404 unless ADMIN_PATH explicitly uses them.
foreach (['admin', 'dashboard', 'cms', 'wp-admin', 'wp-login.php'] as $trapPath) {
    if (config('aiketawa.admin_path') !== $trapPath) {
        Route::any("/{$trapPath}/{any?}", fn () => abort(404))
            ->where('any', '.*');
    }
}
