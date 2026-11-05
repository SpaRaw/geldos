<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Http\FrontendOrigin;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(FrontendOrigin::class)]
final class FrontendOriginTest extends TestCase
{
    public function test_is_final_and_readonly(): void
    {
        $reflection = new ReflectionClass(FrontendOrigin::class);

        self::assertTrue($reflection->isFinal());
        self::assertTrue($reflection->isReadOnly());
    }

    /**
     * @return array<string, array{string, string, string, bool}>
     */
    public static function origins(): array
    {
        return [
            'production host' => ['https://app.sparaw.de', 'https://app.sparaw.de', 'app.sparaw.de', true],
            'trailing slash' => ['https://app.sparaw.de/', 'https://app.sparaw.de', 'app.sparaw.de', true],
            'dev server with port' => ['http://localhost:5173', 'http://localhost:5173', 'localhost:5173', false],
            'upper case is normalized' => ['HTTPS://App.Sparaw.DE', 'https://app.sparaw.de', 'app.sparaw.de', true],
        ];
    }

    #[DataProvider('origins')]
    public function test_it_derives_the_browser_origin_and_the_sanctum_stateful_domain(
        string $url,
        string $origin,
        string $statefulDomain,
        bool $secure,
    ): void {
        $frontend = FrontendOrigin::fromUrl($url);

        self::assertSame($origin, $frontend->origin);
        self::assertSame($statefulDomain, $frontend->statefulDomain);
        self::assertSame($secure, $frontend->secure);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function notAnOrigin(): array
    {
        return [
            'empty' => [''],
            'no scheme' => ['app.sparaw.de'],
            'other scheme' => ['ftp://app.sparaw.de'],
            'path' => ['https://sparaw.de/app'],
            'query' => ['https://app.sparaw.de/?x=1'],
            'fragment' => ['https://app.sparaw.de/#x'],
            'credentials' => ['https://user:pass@app.sparaw.de'],
        ];
    }

    #[DataProvider('notAnOrigin')]
    public function test_it_rejects_anything_but_a_bare_http_origin(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('FRONTEND_URL');

        FrontendOrigin::fromUrl($url);
    }

    /**
     * @return array<string, array{string, string, string, bool}>
     */
    public static function cookieSharing(): array
    {
        return [
            'same host needs no cookie domain' => ['http://localhost:5173', 'http://localhost:8000', '', true],
            'split hosts without cookie domain' => ['https://app.sparaw.de', 'https://api.sparaw.de', '', false],
            'parent domain with leading dot' => ['https://app.sparaw.de', 'https://api.sparaw.de', '.sparaw.de', true],
            'parent domain without dot' => ['https://app.sparaw.de', 'https://api.sparaw.de', 'sparaw.de', true],
            'cookie domain is the api host only' => ['https://app.sparaw.de', 'https://api.sparaw.de', 'api.sparaw.de', false],
            'cookie domain of another site' => ['https://app.sparaw.de', 'https://api.sparaw.de', '.example.com', false],
            'suffix that is no parent' => ['https://app.sparaw.de', 'https://api.sparaw.de', 'raw.de', false],
            'api url without host' => ['https://app.sparaw.de', 'not a url', '.sparaw.de', false],
        ];
    }

    #[DataProvider('cookieSharing')]
    public function test_it_knows_whether_the_spa_can_read_the_api_cookies(
        string $frontendUrl,
        string $apiUrl,
        string $cookieDomain,
        bool $expected,
    ): void {
        self::assertSame($expected, FrontendOrigin::fromUrl($frontendUrl)->sharesCookiesWith($apiUrl, $cookieDomain));
    }
}
