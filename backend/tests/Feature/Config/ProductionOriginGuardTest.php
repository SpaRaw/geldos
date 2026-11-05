<?php

declare(strict_types=1);

namespace Tests\Feature\Config;

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Application;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * In production a web request must not run with an SPA origin that cannot use the API: FRONTEND_URL must be
 * https, and split hosts need a SESSION_DOMAIN that covers both. The app boots as for a web request here,
 * because console runs (builds, cron) skip the check.
 */
#[CoversClass(AppServiceProvider::class)]
final class ProductionOriginGuardTest extends TestCase
{
    #[Override]
    protected function tearDown(): void
    {
        unset($_SERVER['APP_RUNNING_IN_CONSOLE'], $_ENV['APP_RUNNING_IN_CONSOLE']);
        putenv('APP_RUNNING_IN_CONSOLE');

        parent::tearDown();
    }

    /**
     * Boots the app as for a web request: the guard skips console runs.
     */
    #[Override]
    public function createApplication(): Application
    {
        $_SERVER['APP_RUNNING_IN_CONSOLE'] = $_ENV['APP_RUNNING_IN_CONSOLE'] = 'false';
        putenv('APP_RUNNING_IN_CONSOLE=false');

        return parent::createApplication();
    }

    public function test_the_app_boots_as_for_a_web_request(): void
    {
        self::assertFalse($this->app->runningInConsole());
    }

    public function test_production_boot_passes_with_a_split_origin_on_one_cookie_domain(): void
    {
        $this->bootProduction('https://api.sparaw.de', 'https://app.sparaw.de', '.sparaw.de');

        $this->expectNotToPerformAssertions();
    }

    public function test_production_boot_passes_with_one_https_origin_and_no_cookie_domain(): void
    {
        $this->bootProduction('https://geldos.sparaw.de', 'https://geldos.sparaw.de', '');

        $this->expectNotToPerformAssertions();
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function brokenProductionOrigins(): array
    {
        return [
            'plain http frontend' => ['https://api.sparaw.de', 'http://app.sparaw.de', '.sparaw.de', 'FRONTEND_URL must use https'],
            'split hosts without cookie domain' => ['https://api.sparaw.de', 'https://app.sparaw.de', '', 'SESSION_DOMAIN'],
            'cookie domain of the api only' => ['https://api.sparaw.de', 'https://app.sparaw.de', 'api.sparaw.de', 'SESSION_DOMAIN'],
            'frontend url with a path' => ['https://api.sparaw.de', 'https://sparaw.de/app', '.sparaw.de', 'FRONTEND_URL'],
        ];
    }

    #[DataProvider('brokenProductionOrigins')]
    public function test_production_boot_fails_when_the_spa_cannot_use_the_api(
        string $appUrl,
        string $frontendUrl,
        string $cookieDomain,
        string $message,
    ): void {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);

        $this->bootProduction($appUrl, $frontendUrl, $cookieDomain);
    }

    public function test_non_production_boot_allows_a_plain_http_frontend(): void
    {
        config(['app.url' => 'http://localhost:8000', 'app.frontend_url' => 'http://localhost:5173', 'session.domain' => null]);

        new AppServiceProvider($this->app)->boot();

        $this->expectNotToPerformAssertions();
    }

    /**
     * @param string $cookieDomain SESSION_DOMAIN; empty for host-only cookies.
     */
    private function bootProduction(string $appUrl, string $frontendUrl, string $cookieDomain): void
    {
        $this->app['env'] = 'production';
        config([
            'session.secure' => true,
            'session.encrypt' => true,
            'session.domain' => $cookieDomain === '' ? null : $cookieDomain,
            'app.url' => $appUrl,
            'app.frontend_url' => $frontendUrl,
        ]);

        new AppServiceProvider($this->app)->boot();
    }
}
