<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Middleware;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Support\Facades\File;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function dirname;

#[CoversClass(SecurityHeaders::class)]
final class SecurityHeadersTest extends TestCase
{
    private string $indexPath;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->indexPath = storage_path('framework/testing/security-headers-index.html');
        File::ensureDirectoryExists(dirname($this->indexPath));
        File::put($this->indexPath, '<!doctype html><title>Geldos</title>');
        config()->set('geldos.spa_index', $this->indexPath);
    }

    #[Override]
    protected function tearDown(): void
    {
        File::delete($this->indexPath);

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function paths(): iterable
    {
        yield 'api (unauthenticated 401)' => ['/api/v1/user'];

        yield 'spa index' => ['/'];

        yield 'friend landing' => ['/f/' . str_repeat('a', 43)];

        yield 'unknown api route (404)' => ['/api/v1/does-not-exist'];
    }

    #[DataProvider('paths')]
    public function test_sets_the_security_headers(string $path): void
    {
        $response = $this->get($path);

        $response->assertHeader('Referrer-Policy', 'strict-origin');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');
    }

    #[DataProvider('paths')]
    public function test_csp_restricts_to_self_and_forbids_framing(string $path): void
    {
        $csp = (string) $this->get($path)->headers->get('Content-Security-Policy');

        self::assertStringContainsString("default-src 'self'", $csp);
        self::assertStringContainsString("frame-ancestors 'none'", $csp);
        self::assertStringContainsString("object-src 'none'", $csp);
        self::assertStringContainsString("base-uri 'self'", $csp);
        self::assertStringNotContainsString('*', $csp);
    }

    public function test_referrer_policy_keeps_an_origin_referer_for_sanctum(): void
    {
        $policy = (string) $this->get('/')->headers->get('Referrer-Policy');

        self::assertNotSame('no-referrer', $policy);
        self::assertSame('strict-origin', $policy);
    }

    #[DataProvider('paths')]
    public function test_referrer_policy_never_exposes_the_path(string $path): void
    {
        $policy = (string) $this->get($path)->headers->get('Referrer-Policy');

        self::assertNotContains($policy, ['', 'unsafe-url', 'same-origin', 'origin-when-cross-origin', 'no-referrer-when-downgrade']);
        self::assertContains($policy, ['strict-origin', 'origin', 'no-referrer']);
    }

    public function test_no_hsts_over_plain_http(): void
    {
        $this->get('http://localhost/')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_over_https(): void
    {
        $this->get('https://localhost/')->assertHeader(
            'Strict-Transport-Security',
            'max-age=31536000; includeSubDomains',
        );
    }
}
