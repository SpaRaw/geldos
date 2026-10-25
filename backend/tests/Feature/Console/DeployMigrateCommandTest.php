<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Console\Commands\DeployMigrate;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

use function dirname;

#[CoversClass(DeployMigrate::class)]
final class DeployMigrateCommandTest extends TestCase
{
    private string $flag;

    protected function setUp(): void
    {
        parent::setUp();

        $this->flag = storage_path('app/deploy/migrate.flag');
        File::delete($this->flag);
    }

    protected function tearDown(): void
    {
        File::delete($this->flag);

        parent::tearDown();
    }

    public function test_without_flag_it_does_nothing(): void
    {
        self::assertSame(0, Artisan::call('deploy:migrate'));

        self::assertSame('', mb_trim(Artisan::output()));
    }

    public function test_with_flag_it_migrates_and_deletes_the_flag(): void
    {
        File::ensureDirectoryExists(dirname($this->flag));
        File::put($this->flag, '');

        self::assertSame(0, Artisan::call('deploy:migrate'));

        self::assertNotSame('', mb_trim(Artisan::output()));
        self::assertTrue(Schema::hasTable('users'));
        self::assertFileDoesNotExist($this->flag);
    }

    public function test_schedule_contains_deploy_migrate_and_queue_worker_every_minute(): void
    {
        $events = collect(app(Schedule::class)->events());

        $migrate = $events->first(static fn(ScheduledEvent $e): bool => str_contains((string) $e->command, 'deploy:migrate'));
        $queue = $events->first(static fn(ScheduledEvent $e): bool => str_contains((string) $e->command, 'queue:work'));

        self::assertInstanceOf(ScheduledEvent::class, $migrate);
        self::assertInstanceOf(ScheduledEvent::class, $queue);
        self::assertSame('* * * * *', $migrate->expression);
        self::assertSame('* * * * *', $queue->expression);
        self::assertStringContainsString('--stop-when-empty', (string) $queue->command);
        self::assertStringContainsString('--max-time=50', (string) $queue->command);
        self::assertTrue($queue->withoutOverlapping);
        self::assertSame(2, $migrate->expiresAt);
        self::assertSame(2, $queue->expiresAt);
        self::assertSame(storage_path('logs/deploy-migrate.log'), $migrate->output);
    }

    public function test_no_http_route_triggers_migrations(): void
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            self::assertStringNotContainsStringIgnoringCase('migrat', $route->uri());
            self::assertStringNotContainsStringIgnoringCase('deploy', $route->uri());
        }
    }
}
