<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The API has no login route to send guests to. Every unauthenticated request gets 401 JSON, whatever it
 * accepts: a plain browser or curl request, or an avatar `<img>` after the session expired (issue #255).
 */
#[CoversNothing]
final class UnauthenticatedRequestTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function protectedRoutes(): iterable
    {
        yield 'current user' => ['/api/v1/user'];

        yield 'avatar image' => ['/api/v1/users/1/avatar'];
    }

    #[DataProvider('protectedRoutes')]
    public function test_a_guest_that_does_not_ask_for_json_gets_401_json(string $path): void
    {
        $this->get($path, ['Accept' => 'text/html,*/*'])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    #[DataProvider('protectedRoutes')]
    public function test_a_guest_image_request_from_the_spa_gets_401_json(string $path): void
    {
        $this->get($path, ['Origin' => config()->string('app.frontend_url'), 'Accept' => 'image/avif,image/webp,*/*'])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_a_json_request_still_gets_401_json(): void
    {
        $this->getJson('/api/v1/user')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }
}
