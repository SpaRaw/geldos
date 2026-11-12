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

// Shortly after Berlin midnight, so a new day's occurrences are booked on that day (TRA-05).
Schedule::command('ledger:generate-recurring')->dailyAt('00:05')->timezone('Europe/Berlin')->withoutOverlapping(60);

// After the recurring run of the same midnight, so the new month's settlement sees the freshly booked
// transactions. Month-end settlement of automatic-mode shared accounts (GEM-08).
Schedule::command('shared:auto-settle')->monthlyOn(1, '00:30')->timezone('Europe/Berlin')->withoutOverlapping(60);

// Before the auto-settlement and after the recurring run: month-end close of every active private account (ABS-02).
Schedule::command('ledger:close-accounts')->monthlyOn(1, '00:15')->timezone('Europe/Berlin')->withoutOverlapping(60);
