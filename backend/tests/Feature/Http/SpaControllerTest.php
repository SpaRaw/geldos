<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use App\Http\Controllers\SpaController;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\File;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function dirname;

#[CoversClass(SpaController::class)]
#[CoversClass(AppServiceProvider::class)]
final class SpaControllerTest extends TestCase
{
    private string $indexPath;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->indexPath = storage_path('framework/testing/spa-index.html');
        File::ensureDirectoryExists(dirname($this->indexPath));
        File::put($this->indexPath, '<!doctype html><title>Geldos</title><div id="root"></div>');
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
    public static function spaPaths(): iterable
    {
        yield 'root' => ['/'];

        yield 'deep link' => ['/accounts/42/transactions'];
    }

    #[DataProvider('spaPaths')]
    public function test_it_serves_the_spa_index_for_client_side_routes(string $path): void
    {
        $response = $this->get($path);

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/html; charset=UTF-8');
        $response->assertSee('<div id="root"></div>', escape: false);
    }

    public function test_it_returns_service_unavailable_when_the_spa_is_not_built(): void
    {
        File::delete($this->indexPath);

        $this->get('/')->assertServiceUnavailable();
    }

    public function test_unknown_api_routes_return_json_not_found_instead_of_the_spa(): void
    {
        $this->getJson('/api/v1/does-not-exist')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }
}
