<?php

declare(strict_types=1);

namespace Tests\Unit\Http\RateLimiting;

use App\Http\RateLimiting\LoginRateLimit;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LoginRateLimit::class)]
final class LoginRateLimitTest extends TestCase
{
    private const string IP = '203.0.113.7';

    public function test_a_known_email_is_keyed_by_the_user_id(): void
    {
        $user = self::createStub(Authenticatable::class);
        $user->method('getAuthIdentifier')->willReturn(42);
        $users = $this->createMock(UserProvider::class);
        $users->expects(self::once())
            ->method('retrieveByCredentials')
            ->with(['email' => 'Victim@Example.test'])
            ->willReturn($user);

        $limit = $this->rateLimit($users)->limit($this->loginRequest('Victim@Example.test'))[0];

        self::assertSame('user:42|' . self::IP, $limit->key);
        self::assertSame(5, $limit->maxAttempts);
        self::assertSame(60, $limit->decaySeconds);
    }

    public function test_the_case_folded_email_is_looked_up_when_the_raw_email_finds_nobody(): void
    {
        $user = self::createStub(Authenticatable::class);
        $user->method('getAuthIdentifier')->willReturn(42);
        $users = $this->createMock(UserProvider::class);
        $users->expects(self::exactly(2))->method('retrieveByCredentials')->willReturnMap([
            [['email' => 'Victim@Example.test'], null],
            [['email' => 'victim@example.test'], $user],
        ]);

        $limit = $this->rateLimit($users)->limit($this->loginRequest('Victim@Example.test'))[0];

        self::assertSame('user:42|' . self::IP, $limit->key);
    }

    public function test_an_already_folded_email_is_looked_up_once(): void
    {
        $users = $this->createMock(UserProvider::class);
        $users->expects(self::once())->method('retrieveByCredentials')->willReturn(null);

        $limit = $this->rateLimit($users)->limit($this->loginRequest('nobody@example.test'))[0];

        self::assertSame('email:nobody@example.test|' . self::IP, $limit->key);
    }

    public function test_an_email_too_long_to_log_in_is_not_looked_up(): void
    {
        $users = $this->createMock(UserProvider::class);
        $users->expects(self::never())->method('retrieveByCredentials');
        // 256 characters: one more than the `max:255` rule allows.
        $email = str_repeat('ä', 243) . '@example.test';

        $limit = $this->rateLimit($users)->limit($this->loginRequest($email))[0];

        self::assertSame('email:' . mb_strtolower($email) . '|' . self::IP, $limit->key);
    }

    public function test_an_email_of_the_maximum_length_is_looked_up(): void
    {
        $users = $this->createMock(UserProvider::class);
        $users->expects(self::once())->method('retrieveByCredentials')->willReturn(null);

        $this->rateLimit($users)->limit($this->loginRequest(str_repeat('ä', 242) . '@example.test'))[0];
    }

    public function test_the_key_is_looked_up_once_per_request(): void
    {
        $users = $this->createMock(UserProvider::class);
        $users->expects(self::once())->method('retrieveByCredentials')->willReturn(null);
        $rateLimit = $this->rateLimit($users);
        $request = $this->loginRequest('nobody@example.test');

        $first = $rateLimit->limit($request)[0]->key;
        $rateLimit->clear($request);

        self::assertSame($first, $rateLimit->limit($request)[0]->key);
    }

    public function test_an_unknown_email_is_keyed_by_the_case_folded_email(): void
    {
        $users = self::createStub(UserProvider::class);
        $users->method('retrieveByCredentials')->willReturn(null);

        $limit = $this->rateLimit($users)->limit($this->loginRequest('Nobody@Example.test'))[0];

        self::assertSame('email:nobody@example.test|' . self::IP, $limit->key);
    }

    public function test_a_user_without_a_scalar_identifier_falls_back_to_the_email_key(): void
    {
        $user = self::createStub(Authenticatable::class);
        $user->method('getAuthIdentifier')->willReturn(null);
        $users = self::createStub(UserProvider::class);
        $users->method('retrieveByCredentials')->willReturn($user);

        $limit = $this->rateLimit($users)->limit($this->loginRequest('ghost@example.test'))[0];

        self::assertSame('email:ghost@example.test|' . self::IP, $limit->key);
    }

    public function test_a_malformed_email_shares_one_bucket_without_a_lookup(): void
    {
        $users = $this->createMock(UserProvider::class);
        $users->expects(self::never())->method('retrieveByCredentials');

        $request = Request::create('/api/v1/auth/login', 'POST', ['email' => ['a@example.test']], server: ['REMOTE_ADDR' => self::IP]);

        self::assertSame('email:|' . self::IP, $this->rateLimit($users)->limit($request)[0]->key);
    }

    public function test_clear_resets_the_hits_of_the_same_key(): void
    {
        $user = self::createStub(Authenticatable::class);
        $user->method('getAuthIdentifier')->willReturn(42);
        $users = self::createStub(UserProvider::class);
        $users->method('retrieveByCredentials')->willReturn($user);
        $limiter = new RateLimiter(new Repository(new ArrayStore()));
        $rateLimit = new LoginRateLimit($limiter, $users);
        $request = $this->loginRequest('victim@example.test');

        $key = $rateLimit->limit($request)[0]->key;
        self::assertIsString($key);
        // The throttle middleware stores the hits of a named limiter under md5(name . key).
        $hashedKey = md5(LoginRateLimit::NAME . $key);
        $limiter->hit($hashedKey);
        $rateLimit->clear($request);

        self::assertSame(0, $limiter->attempts($hashedKey));
    }

    public function test_the_ip_limit_is_twenty_per_minute_and_ignores_the_email(): void
    {
        $ip = $this->rateLimit(self::createStub(UserProvider::class))->limit($this->loginRequest('a@example.test'))[1];

        self::assertSame(20, $ip->maxAttempts);
        self::assertSame(60, $ip->decaySeconds);
        self::assertSame('ip:' . self::IP, $ip->key);
    }

    public function test_a_request_to_an_exhausted_account_bucket_still_hits_the_ip_bucket(): void
    {
        $users = self::createStub(UserProvider::class);
        $limiter = new RateLimiter(new Repository(new ArrayStore()));
        $rateLimit = new LoginRateLimit($limiter, $users);
        $request = $this->loginRequest('a@example.test');

        for ($hit = 0; $hit < 5; ++$hit) {
            $limiter->hit(md5(LoginRateLimit::NAME . 'email:a@example.test|' . self::IP));
        }

        $rateLimit->limit($request);

        self::assertSame(1, $limiter->attempts(md5(LoginRateLimit::NAME . 'ip:' . self::IP)));
    }

    public function test_clear_leaves_the_ip_bucket_alone(): void
    {
        $limiter = new RateLimiter(new Repository(new ArrayStore()));
        $rateLimit = new LoginRateLimit($limiter, self::createStub(UserProvider::class));
        $request = $this->loginRequest('a@example.test');
        $ipKey = md5(LoginRateLimit::NAME . 'ip:' . self::IP);
        $limiter->hit($ipKey);

        $rateLimit->clear($request);

        self::assertSame(1, $limiter->attempts($ipKey));
    }

    private function rateLimit(UserProvider $users): LoginRateLimit
    {
        return new LoginRateLimit(new RateLimiter(new Repository(new ArrayStore())), $users);
    }

    private function loginRequest(string $email): Request
    {
        return Request::create('/api/v1/auth/login', 'POST', ['email' => $email], server: ['REMOTE_ADDR' => self::IP]);
    }
}
