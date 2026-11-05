<?php

declare(strict_types=1);

namespace Tests\Feature\Config;

use App\Providers\AppServiceProvider;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * The SPA runs on its own origin (FRONTEND_URL, e.g. https://app.sparaw.de) and the API on APP_URL
 * (e.g. https://api.sparaw.de). CORS, Sanctum and the production boot check are derived from these values.
 */
#[CoversClass(AppServiceProvider::class)]
final class FrontendOriginConfigTest extends TestCase
{
    private const array VARS = ['APP_URL', 'FRONTEND_URL', 'SANCTUM_STATEFUL_DOMAINS'];

    /** @var array<string, string> */
    private array $saved = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::VARS as $name) {
            $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

            if (is_string($value)) {
                $this->saved[$name] = $value;
            }
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach (self::VARS as $name) {
            $this->clear($name);
        }

        foreach ($this->saved as $name => $value) {
            $this->write($name, $value);
        }
        parent::tearDown();
    }

    public function test_frontend_url_defaults_to_the_app_url_for_a_same_origin_setup(): void
    {
        $config = $this->appConfig(['APP_URL' => 'http://localhost:8000']);

        self::assertSame('http://localhost:8000', $config['frontend_url']);
    }

    public function test_frontend_url_is_read_from_the_env(): void
    {
        $config = $this->appConfig(['APP_URL' => 'https://api.sparaw.de', 'FRONTEND_URL' => 'https://app.sparaw.de']);

        self::assertSame('https://app.sparaw.de', $config['frontend_url']);
    }

    public function test_cors_allows_only_the_frontend_origin_with_credentials(): void
    {
        $config = $this->corsConfig(['APP_URL' => 'https://api.sparaw.de', 'FRONTEND_URL' => 'https://app.sparaw.de/']);

        self::assertSame(['https://app.sparaw.de'], $config['allowed_origins']);
        self::assertSame([], $config['allowed_origins_patterns']);
        self::assertTrue($config['supports_credentials']);
        self::assertSame(['api/*', 'sanctum/csrf-cookie'], $config['paths']);
        self::assertContains('Retry-After', $config['exposed_headers']);
    }

    public function test_the_frontend_host_is_always_stateful_for_sanctum(): void
    {
        $config = $this->sanctumConfig([
            'APP_URL' => 'https://api.sparaw.de',
            'FRONTEND_URL' => 'https://app.sparaw.de',
            'SANCTUM_STATEFUL_DOMAINS' => 'localhost:5173',
        ]);

        self::assertSame(['localhost:5173', 'app.sparaw.de'], $config['stateful']);
    }

    public function test_the_frontend_port_is_part_of_the_stateful_domain(): void
    {
        $config = $this->sanctumConfig(['APP_URL' => 'http://localhost:8100', 'FRONTEND_URL' => 'http://localhost:11100']);

        self::assertContains('localhost:11100', $config['stateful']);
    }

    public function test_cors_answers_a_preflight_from_the_frontend_origin(): void
    {
        $origin = config()->string('cors.allowed_origins.0');

        $this->call('OPTIONS', '/api/v1/auth/login', server: [
            'HTTP_ORIGIN' => $origin,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type,x-xsrf-token',
        ])
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', $origin)
            ->assertHeader('Access-Control-Allow-Credentials', 'true')
            ->assertHeader('Access-Control-Allow-Headers', 'content-type,x-xsrf-token');
    }

    public function test_a_throttled_response_lets_the_frontend_read_retry_after(): void
    {
        $origin = config()->string('cors.allowed_origins.0');

        // forgot-password allows 5 requests per minute.
        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $this->postJson('/api/v1/auth/forgot-password', ['email' => 'max@example.com'], ['Origin' => $origin]);
        }

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'max@example.com'], ['Origin' => $origin])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertHeader('Access-Control-Allow-Origin', $origin)
            ->assertHeader('Access-Control-Allow-Credentials', 'true')
            ->assertHeader('Access-Control-Expose-Headers', 'Retry-After');
    }

    public function test_cors_exposes_retry_after_to_the_frontend(): void
    {
        $origin = config()->string('cors.allowed_origins.0');

        $this->get('/sanctum/csrf-cookie', ['Origin' => $origin])
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', $origin)
            ->assertHeader('Access-Control-Allow-Credentials', 'true')
            ->assertHeader('Access-Control-Expose-Headers', 'Retry-After');
    }

    /**
     * With one allowed origin, php-cors always answers with that origin. A browser on any other origin sees a
     * mismatch and blocks the response, so the foreign origin must never be echoed back.
     */
    public function test_cors_never_allows_a_foreign_origin(): void
    {
        $foreign = 'https://evil.example';

        $preflight = $this->call('OPTIONS', '/api/v1/auth/login', server: [
            'HTTP_ORIGIN' => $foreign,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);
        $request = $this->get('/sanctum/csrf-cookie', ['Origin' => $foreign]);

        foreach ([$preflight, $request] as $response) {
            self::assertSame(config()->string('cors.allowed_origins.0'), $response->headers->get('Access-Control-Allow-Origin'));
            self::assertNotSame($foreign, $response->headers->get('Access-Control-Allow-Origin'));
        }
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

    /**
     * @param array<string, string> $env
     *
     * @return array{frontend_url: string}
     */
    private function appConfig(array $env): array
    {
        $this->useEnv($env);

        /** @var array{frontend_url: string} */
        return require base_path('config/app.php');
    }

    /**
     * @param array<string, string> $env
     *
     * @return array{paths: list<string>, allowed_origins: list<string>, allowed_origins_patterns: list<string>, exposed_headers: list<string>, supports_credentials: bool}
     */
    private function corsConfig(array $env): array
    {
        $this->useEnv($env);

        /** @var array{paths: list<string>, allowed_origins: list<string>, allowed_origins_patterns: list<string>, exposed_headers: list<string>, supports_credentials: bool} */
        return require base_path('config/cors.php');
    }

    /**
     * @param array<string, string> $env
     *
     * @return array{stateful: list<string>}
     */
    private function sanctumConfig(array $env): array
    {
        $this->useEnv($env);

        /** @var array{stateful: list<string>} */
        return require base_path('config/sanctum.php');
    }

    /**
     * @param array<string, string> $env Variables to set. The other origin variables are unset.
     */
    private function useEnv(array $env): void
    {
        foreach (self::VARS as $var) {
            $this->clear($var);
        }

        foreach ($env as $name => $value) {
            $this->write($name, $value);
        }
    }

    private function clear(string $name): void
    {
        unset($_SERVER[$name], $_ENV[$name]);
        putenv($name);
    }

    private function write(string $name, string $value): void
    {
        $_SERVER[$name] = $_ENV[$name] = $value;
        putenv($name . '=' . $value);
    }
}
