<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('deploy:migrate')->everyMinute()->withoutOverlapping();

// Shared hosting has no permanent worker: drain the database queue every minute.
Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping();
