<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('cctv:check-health --limit=50')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

Schedule::command('cctv:check-health --priority')
    ->everyThirtyMinutes()
    ->withoutOverlapping();

Schedule::command('cctv:repair-offline --sync --limit=200')
    ->dailyAt('06:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();
