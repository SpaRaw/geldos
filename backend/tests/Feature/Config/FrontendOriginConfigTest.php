<?php

declare(strict_types=1);

namespace Tests\Feature\Config;

use App\Providers\AppServiceProvider;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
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

    /**
     * Builds run artisan without .env (composer's package:discover, so APP_ENV defaults to production and
     * FRONTEND_URL to http://localhost). Console commands serve no SPA, so the origin check is for web requests.
     */
    public function test_a_production_console_boot_without_env_skips_the_origin_check(): void
    {
        $this->app['env'] = 'production';
        config([
            'session.secure' => true,
            'session.encrypt' => true,
            'session.domain' => null,
            'app.url' => 'http://localhost',
            'app.frontend_url' => 'http://localhost',
        ]);

        new AppServiceProvider($this->app)->boot();

        self::assertTrue($this->app->runningInConsole());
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
