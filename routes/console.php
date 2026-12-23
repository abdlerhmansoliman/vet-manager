<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('inventory:check-expiring-batches')
    ->dailyAt('08:00')
    ->withoutOverlapping();

Schedule::command('medications:send-reminders')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('care-plan:send-reminders')
    ->everyMinute()
    ->withoutOverlapping();
