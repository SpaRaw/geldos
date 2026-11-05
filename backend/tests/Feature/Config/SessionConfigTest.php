<?php

declare(strict_types=1);

namespace Tests\Feature\Config;

use App\Providers\AppServiceProvider;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(AppServiceProvider::class)]
final class SessionConfigTest extends TestCase
{
    private const array VARS = ['APP_ENV', 'SESSION_SECURE_COOKIE', 'SESSION_ENCRYPT'];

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

    public function test_production_without_vars_is_secure_and_encrypted(): void
    {
        $config = $this->loadConfig(['APP_ENV' => 'production']);

        self::assertTrue($config['secure']);
        self::assertTrue($config['encrypt']);
    }

    public function test_env_can_still_override_in_production(): void
    {
        $config = $this->loadConfig(['APP_ENV' => 'production', 'SESSION_SECURE_COOKIE' => 'false', 'SESSION_ENCRYPT' => 'false']);

        self::assertFalse($config['secure']);
        self::assertFalse($config['encrypt']);
    }

    public function test_local_without_vars_is_not_forced_secure(): void
    {
        $config = $this->loadConfig(['APP_ENV' => 'local']);

        self::assertFalse($config['secure']);
        self::assertFalse($config['encrypt']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function insecureSettings(): array
    {
        return [
            'secure off' => ['secure'],
            'encrypt off' => ['encrypt'],
        ];
    }

    #[DataProvider('insecureSettings')]
    public function test_production_boot_fails_on_insecure_session(string $key): void
    {
        $this->app['env'] = 'production';
        config(['session.secure' => true, 'session.encrypt' => true, 'session.' . $key => false]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('session.' . $key);

        new AppServiceProvider($this->app)->boot();
    }

    public function test_production_boot_passes_with_secure_session(): void
    {
        $this->app['env'] = 'production';
        config([
            'session.secure' => true,
            'session.encrypt' => true,
            'app.url' => 'https://geldos.example',
            'app.frontend_url' => 'https://geldos.example',
        ]);

        new AppServiceProvider($this->app)->boot();

        $this->expectNotToPerformAssertions();
    }

    public function test_non_production_boot_allows_insecure_session(): void
    {
        config(['session.secure' => false, 'session.encrypt' => false]);

        new AppServiceProvider($this->app)->boot();

        $this->expectNotToPerformAssertions();
    }

    /**
     * @param array<string, string> $env Variables to set. All other session variables are unset.
     *
     * @return array{secure: bool, encrypt: bool}
     */
    private function loadConfig(array $env): array
    {
        foreach (self::VARS as $var) {
            $this->clear($var);
        }

        foreach ($env as $name => $value) {
            $this->write($name, $value);
        }

        /** @var array{secure: bool, encrypt: bool} */
        return require base_path('config/session.php');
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
