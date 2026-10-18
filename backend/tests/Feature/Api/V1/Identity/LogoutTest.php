<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Identity;

use App\Actions\Identity\LogoutAction;
use App\Http\Controllers\Api\V1\Identity\LogoutController;
use App\Models\User;
use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Session\Session;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\SendsSpaRequests;
use Tests\TestCase;

#[CoversClass(LogoutController::class)]
#[CoversClass(LogoutAction::class)]
final class LogoutTest extends TestCase
{
    use RefreshDatabase;
    use SendsSpaRequests;

    private const string URL = '/api/v1/auth/logout';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->sendRequestsFromSpa();
    }

    public function test_guests_are_rejected(): void
    {
        $this->postJson(self::URL)->assertUnauthorized();
    }

    public function test_logout_ends_the_login_session(): void
    {
        $user = User::factory()->createOne(['password' => 'correct-horse-battery']);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'correct-horse-battery'])->assertNoContent();
        $this->getJson('/api/v1/user')->assertOk();

        $this->postJson(self::URL)->assertNoContent();

        // A real browser request builds a fresh guard from the (now invalidated) session.
        $this->app->make(AuthManager::class)->forgetGuards();
        $this->getJson('/api/v1/user')->assertUnauthorized();
    }

    public function test_it_invalidates_the_session_and_regenerates_the_csrf_token(): void
    {
        $user = User::factory()->createOne();
        $this->withSession(['_token' => 'old-csrf-token', 'probe' => 'before logout']);

        $response = $this->actingAs($user)->postJson(self::URL);

        $response->assertNoContent();
        self::assertSame('', $response->getContent());
        // Check the "web" guard: auth:sanctum makes "sanctum" the default guard, and that one caches the user.
        $this->assertGuest('web');
        $session = $this->app->make(Session::class);
        self::assertFalse($session->has('probe'));
        self::assertTrue($session->has('_token'));
        self::assertNotSame('old-csrf-token', $session->token());
    }

    public function test_a_stateful_logout_without_a_csrf_token_is_rejected(): void
    {
        $user = User::factory()->createOne();
        $token = $this->enforceCsrfProtection();

        $this->actingAs($user)->postJson(self::URL)->assertStatus(419);
        $this->assertAuthenticatedAs($user, 'web');

        $this->withHeader('X-CSRF-TOKEN', $token)->postJson(self::URL)->assertNoContent();
        $this->assertGuest('web');
    }
}
