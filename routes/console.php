<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

// Phase 6B: daily appointment + bill-due reminders (idempotent).
\Illuminate\Support\Facades\Schedule::command('notifications:send-reminders')
    ->dailyAt('08:00')
    ->timezone('Asia/Karachi')
    ->withoutOverlapping();

// Phase 7: daily hospital backup (database + uploaded files, retention 7).
\Illuminate\Support\Facades\Schedule::command('backup:run')
    ->dailyAt('02:00')
    ->timezone('Asia/Karachi')
    ->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
