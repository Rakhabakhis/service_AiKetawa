<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('jokes:flush-likes')
    ->everyTwoMinutes()
    ->withoutOverlapping();

Schedule::command('tokens:sync-expired')
    ->hourly()
    ->withoutOverlapping();

Schedule::command('jokes:daily-fallback')
    ->dailyAt('00:05')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

Schedule::command('quizzes:daily-generate')
    ->dailyAt('00:15')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

Schedule::command('logs:anonymize-ips')
    ->dailyAt('02:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

Schedule::command('model:prune', ['--chunk' => 2000])
    ->dailyAt('03:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

Schedule::command('horizon:snapshot')
    ->everyFiveMinutes();
