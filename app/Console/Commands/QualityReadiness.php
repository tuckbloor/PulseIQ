<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;
use ZipArchive;

#[Signature('quality:readiness')]
#[Description('Check the configuration required for a single-site PulseIQ installation')]
class QualityReadiness extends Command
{
    public function handle(): int
    {
        try {
            DB::connection()->getPdo();
            $sqlite = DB::getDriverName() === 'sqlite';
        } catch (Throwable) {
            $sqlite = false;
        }

        $checks = [
            'Production environment' => app()->isProduction(),
            'Debug mode disabled' => config('app.debug') === false,
            'Application key configured' => filled(config('app.key')),
            'HTTPS application URL' => parse_url((string) config('app.url'), PHP_URL_SCHEME) === 'https',
            'Secure session cookies' => config('session.secure') === true,
            'SQLite database reachable for recovery' => $sqlite,
            'PHP ZIP extension available' => class_exists(ZipArchive::class),
            'Private storage writable' => is_writable(Storage::disk('local')->path('')),
            'Durable queue configured' => in_array(config('queue.default'), ['database', 'redis', 'sqs', 'beanstalkd'], true),
            'Daily recovery backup configured' => (bool) config('quality.scheduled_backups'),
        ];

        foreach ($checks as $label => $passing) {
            $this->line(($passing ? 'PASS  ' : 'CHECK ').$label);
        }

        $this->line('Verify the queue worker, scheduler and off-host recovery on the target server.');

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}
