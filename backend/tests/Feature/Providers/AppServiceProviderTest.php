<?php

declare(strict_types=1);

namespace Tests\Feature\Providers;

use App\Domain\Friendship\FriendToken;
use App\Domain\Friendship\FriendTokenHasher;
use App\Http\RateLimiting\LoginRateLimit;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Auth\AuthManager;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(AppServiceProvider::class)]
final class AppServiceProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_dates_are_immutable(): void
    {
        $now = Date::now();
        $tomorrow = $now->addDay();

        self::assertNotSame($now, $tomorrow);
        self::assertTrue($now->lessThan($tomorrow));
    }

    public function test_passwords_need_at_least_ten_characters_by_default(): void
    {
        $rules = ['password' => Password::defaults()];

        self::assertTrue(Validator::make(['password' => str_repeat('a', 9)], $rules)->fails());
        self::assertTrue(Validator::make(['password' => str_repeat('a', 10)], $rules)->passes());
    }

    public function test_eloquent_is_strict_outside_production(): void
    {
        self::assertTrue(Model::preventsLazyLoading());
        self::assertTrue(Model::preventsSilentlyDiscardingAttributes());
        self::assertTrue(Model::preventsAccessingMissingAttributes());
    }

    public function test_the_login_limiter_allows_five_attempts_per_minute_per_lowercase_unknown_email_and_ip(): void
    {
        $limiter = $this->app->make(RateLimiter::class)->limiter('login');
        self::assertNotNull($limiter);

        $limit = $limiter($this->loginRequest(['email' => 'Ada@Example.TEST']));

        self::assertInstanceOf(Limit::class, $limit);
        self::assertSame(5, $limit->maxAttempts);
        self::assertSame(60, $limit->decaySeconds);
        self::assertSame('email:ada@example.test|203.0.113.7', $limit->key);
    }

    public function test_the_login_limiter_keys_a_known_email_by_the_user_id(): void
    {
        $user = User::factory()->createOne(['email' => 'ada@example.test']);
        $limiter = $this->app->make(RateLimiter::class)->limiter('login');
        self::assertNotNull($limiter);

        $limit = $limiter($this->loginRequest(['email' => 'Ada@Example.TEST']));

        self::assertInstanceOf(Limit::class, $limit);
        self::assertSame("user:{$user->id}|203.0.113.7", $limit->key);
    }

    public function test_the_login_limiter_refuses_a_web_guard_without_sessions(): void
    {
        config()->set('auth.guards.web', ['driver' => 'token', 'provider' => 'users']);
        $this->app->make(AuthManager::class)->forgetGuards();

        $this->expectException(LogicException::class);

        $this->app->make(LoginRateLimit::class);
    }

    public function test_the_login_limiter_tolerates_non_string_emails(): void
    {
        $limiter = $this->app->make(RateLimiter::class)->limiter('login');
        self::assertNotNull($limiter);

        $limit = $limiter($this->loginRequest(['email' => ['ada@example.test']]));

        self::assertInstanceOf(Limit::class, $limit);
        self::assertSame('email:|203.0.113.7', $limit->key);
    }

    public function test_the_friend_token_hasher_is_keyed_by_the_app_key(): void
    {
        $token = new FriendToken(str_repeat('a', 43));
        $appKey = config('app.key');
        self::assertIsString($appKey);

        self::assertSame(FriendTokenHasher::fromAppKey($appKey)->hash($token), $this->app->make(FriendTokenHasher::class)->hash($token));

        config()->set('app.key', 'base64:ZmVkY2JhOTg3NjU0MzIxMGZlZGNiYTk4NzY1NDMyMTA=');
        $this->app->forgetInstance(FriendTokenHasher::class);

        self::assertSame(
            FriendTokenHasher::fromAppKey('base64:ZmVkY2JhOTg3NjU0MzIxMGZlZGNiYTk4NzY1NDMyMTA=')->hash($token),
            $this->app->make(FriendTokenHasher::class)->hash($token),
        );
    }

    public function test_the_stateful_guard_resolves_to_the_shared_web_guard(): void
    {
        self::assertSame(Auth::guard('web'), $this->app->make(StatefulGuard::class));
    }

    public function test_the_stateful_guard_binding_refuses_a_web_guard_without_sessions(): void
    {
        config()->set('auth.guards.web', ['driver' => 'token', 'provider' => 'users']);
        $this->app->make(AuthManager::class)->forgetGuards();

        $this->expectException(LogicException::class);

        $this->app->make(StatefulGuard::class);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function loginRequest(array $payload): Request
    {
        return Request::create('/api/v1/auth/login', 'POST', $payload, server: ['REMOTE_ADDR' => '203.0.113.7']);
    }
}
