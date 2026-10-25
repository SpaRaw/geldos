<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Short mutex expiry (minutes): a fatal error skips mutex release and must not stall the job for 24 h.
Schedule::command('deploy:migrate')
    ->everyMinute()
    ->withoutOverlapping(2)
    ->appendOutputTo(storage_path('logs/deploy-migrate.log'));

// Shared hosting has no permanent worker: drain the database queue every minute.
Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping(2);
