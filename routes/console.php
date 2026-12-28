<?php

use App\Support\StoreClock;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('pos:backup')
    ->everyMinute()
    ->when(fn (): bool => StoreClock::now()->format('H:i') === config('pos.backup_time'))
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('pos:daily-report')
    ->everyMinute()
    ->when(fn (): bool => StoreClock::now()->format('H:i') === config('pos.report_time')
        && (filled(config('pos.report_emails')) || filled(config('pos.telegram_bot_token'))))
    ->withoutOverlapping()
    ->onOneServer();
