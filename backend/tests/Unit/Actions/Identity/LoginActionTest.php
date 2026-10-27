<?php

declare(strict_types=1);

namespace Tests\Unit\Actions\Identity;

use App\Actions\Identity\EmailTwoFactorCode;
use App\Actions\Identity\LoginAction;
use App\Actions\Identity\LoginResult;
use App\Actions\Identity\PendingTwoFactorLogin;
use App\Domain\Identity\Exceptions\NoPendingTwoFactorLogin;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LoginAction::class)]
#[CoversClass(LoginResult::class)]
#[CoversClass(PendingTwoFactorLogin::class)]
final class LoginActionTest extends TestCase
{
    #[Override]
    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function rememberFlags(): iterable
    {
        yield 'remembered' => [true];

        yield 'session only' => [false];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function momentsAfterExpiry(): iterable
    {
        yield 'exactly five minutes' => ['2026-10-25 12:05:00'];

        yield 'one second later' => ['2026-10-25 12:05:01'];
    }

    #[DataProvider('rememberFlags')]
    public function test_valid_credentials_authenticate_the_user(bool $remember): void
    {
        $user = new User();
        $guard = $this->createMock(StatefulGuard::class);
        $guard->expects(self::once())->method('login')->with($user, $remember);

        $result = new LoginAction($guard, $this->provider($user, true), $this->pending(), $this->hasher(), $this->emailCode())
            ->handle('ada@example.test', 'secret-pass', $remember);

        self::assertSame(LoginResult::Authenticated, $result);
    }

    public function test_a_wrong_password_is_reported_without_throwing_or_logging_in(): void
    {
        $guard = $this->createMock(StatefulGuard::class);
        $guard->expects(self::never())->method('login');

        $result = new LoginAction($guard, $this->provider(new User(), false), $this->pending(), $this->hasher(), $this->emailCode())
            ->handle('ada@example.test', 'wrong-pass', false);

        self::assertSame(LoginResult::InvalidCredentials, $result);
    }

    public function test_an_unknown_email_is_reported_like_a_wrong_password(): void
    {
        $guard = $this->createMock(StatefulGuard::class);
        $guard->expects(self::never())->method('login');

        $result = new LoginAction($guard, $this->providerWithoutUser(), $this->pending(), $this->hasher(), $this->emailCode())
            ->handle('nobody@example.test', 'secret-pass', false);

        self::assertSame(LoginResult::InvalidCredentials, $result);
    }

    public function test_an_unknown_email_still_runs_one_hash_check(): void
    {
        $hasher = $this->createMock(Hasher::class);
        $hasher->expects(self::once())->method('check')->with('secret-pass', self::isString())->willReturn(false);

        new LoginAction(self::createStub(StatefulGuard::class), $this->providerWithoutUser(), $this->pending(), $hasher, $this->emailCode())
            ->handle('nobody@example.test', 'secret-pass', false);
    }

    public function test_a_known_email_does_not_run_the_dummy_hash_check(): void
    {
        $hasher = $this->createMock(Hasher::class);
        $hasher->expects(self::never())->method('check');

        new LoginAction(self::createStub(StatefulGuard::class), $this->provider(new User(), false), $this->pending(), $hasher, $this->emailCode())
            ->handle('ada@example.test', 'wrong-pass', false);
    }

    public function test_an_unconfirmed_setup_does_not_require_a_code(): void
    {
        $user = new User();
        $user->setRawAttributes(['id' => 7, 'two_factor_method' => 'totp', 'two_factor_confirmed_at' => null]);
        $guard = $this->createMock(StatefulGuard::class);
        $guard->expects(self::once())->method('login');

        $result = new LoginAction($guard, $this->provider($user, true), $this->pending(), $this->hasher(), $this->emailCode())
            ->handle('ada@example.test', 'secret-pass', false);

        self::assertSame(LoginResult::Authenticated, $result);
    }

    /**
     * @throws NoPendingTwoFactorLogin
     */
    public function test_a_pending_login_is_valid_until_five_minutes_passed(): void
    {
        CarbonImmutable::setTestNow('2026-10-25 12:00:00');
        $pending = $this->pending();
        $pending->begin(7, true);

        CarbonImmutable::setTestNow('2026-10-25 12:04:59');

        self::assertSame(['user_id' => 7, 'remember' => true], $pending->current());
    }

    /**
     * @throws NoPendingTwoFactorLogin
     */
    #[DataProvider('momentsAfterExpiry')]
    public function test_a_pending_login_expires_after_five_minutes(string $now): void
    {
        CarbonImmutable::setTestNow('2026-10-25 12:00:00');
        $pending = $this->pending();
        $pending->begin(7, false);
        CarbonImmutable::setTestNow($now);

        $this->expectException(NoPendingTwoFactorLogin::class);

        $pending->current();
    }

    /**
     * @throws NoPendingTwoFactorLogin
     */
    public function test_a_pending_login_ends_after_five_wrong_codes(): void
    {
        $pending = $this->pending();
        $pending->begin(7, false);

        for ($i = 1; $i < PendingTwoFactorLogin::MAX_FAILED_CODES; $i++) {
            $pending->recordFailure();
            self::assertSame(7, $pending->current()['user_id'], "still pending after {$i} failures");
        }

        $pending->recordFailure();

        $this->expectException(NoPendingTwoFactorLogin::class);

        $pending->current();
    }

    /**
     * @throws NoPendingTwoFactorLogin
     */
    public function test_recording_a_failure_without_a_pending_login_is_harmless(): void
    {
        $pending = $this->pending();

        $pending->recordFailure();

        $this->expectException(NoPendingTwoFactorLogin::class);

        $pending->current();
    }

    private function emailCode(): EmailTwoFactorCode
    {
        return new EmailTwoFactorCode(self::createStub(Hasher::class), self::createStub(Dispatcher::class));
    }

    private function hasher(): Hasher
    {
        return self::createStub(Hasher::class);
    }

    private function pending(): PendingTwoFactorLogin
    {
        return new PendingTwoFactorLogin(new Store('test', new ArraySessionHandler(120)));
    }

    private function provider(User $user, bool $passwordMatches): UserProvider
    {
        $provider = self::createStub(UserProvider::class);
        $provider->method('retrieveByCredentials')->willReturn($user);
        $provider->method('validateCredentials')->willReturn($passwordMatches);

        return $provider;
    }

    private function providerWithoutUser(): UserProvider
    {
        $provider = self::createStub(UserProvider::class);
        $provider->method('retrieveByCredentials')->willReturn(null);

        return $provider;
    }
}
