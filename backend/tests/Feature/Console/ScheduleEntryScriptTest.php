<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\TestCase;

/**
 * `schedule.php` is the cron entry point for the managed server, whose cron panel starts a PHP file
 * without arguments (docs/deploy.md). It must behave like `php artisan schedule:run`.
 */
#[CoversNothing]
final class ScheduleEntryScriptTest extends TestCase
{
    public function test_it_runs_the_every_minute_schedule_without_arguments(): void
    {
        $result = Process::path(base_path())->timeout(60)->run([PHP_BINARY, 'schedule.php']);

        self::assertTrue($result->successful(), $result->errorOutput());
        self::assertStringContainsString('deploy:migrate', $result->output());
        self::assertStringContainsString('queue:work', $result->output());
    }
}
