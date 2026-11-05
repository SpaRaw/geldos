<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The API host (api.sparaw.de) serves the API only. The SPA lives on its own host (FRONTEND_URL).
 */
#[CoversNothing]
final class ApiHostTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function spaRoutes(): iterable
    {
        yield 'root' => ['/'];

        yield 'client-side route' => ['/accounts'];

        yield 'friend landing' => ['/f/' . str_repeat('a', 43)];
    }

    #[DataProvider('spaRoutes')]
    public function test_spa_routes_are_not_served_by_the_api(string $path): void
    {
        $this->get($path)->assertNotFound();
    }

    public function test_the_health_check_stays_reachable(): void
    {
        $this->get('/up')->assertOk();
    }
}
