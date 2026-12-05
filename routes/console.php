<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('quality:recovery')->dailyAt((string) config('quality.backup_at'))
    ->when(fn (): bool => (bool) config('quality.scheduled_backups'))
    ->withoutOverlapping()
    ->onFailure(fn () => Log::error('The scheduled PulseIQ backup failed.'));
