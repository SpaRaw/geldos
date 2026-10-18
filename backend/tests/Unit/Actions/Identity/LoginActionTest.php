<?php

declare(strict_types=1);

namespace Tests\Unit\Actions\Identity;

use App\Actions\Identity\LoginAction;
use App\Actions\Identity\LoginResult;
use Illuminate\Contracts\Auth\StatefulGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LoginAction::class)]
#[CoversClass(LoginResult::class)]
final class LoginActionTest extends TestCase
{
    /**
     * @return iterable<string, array{bool}>
     */
    public static function rememberFlags(): iterable
    {
        yield 'remembered' => [true];

        yield 'session only' => [false];
    }

    #[DataProvider('rememberFlags')]
    public function test_valid_credentials_authenticate_the_user(bool $remember): void
    {
        $guard = $this->createMock(StatefulGuard::class);
        $guard->expects(self::once())
            ->method('attempt')
            ->with(['email' => 'ada@example.test', 'password' => 'secret-pass'], $remember)
            ->willReturn(true);

        $result = new LoginAction($guard)->handle('ada@example.test', 'secret-pass', $remember);

        self::assertSame(LoginResult::Authenticated, $result);
    }

    public function test_rejected_credentials_are_reported_without_throwing(): void
    {
        $guard = self::createStub(StatefulGuard::class);
        $guard->method('attempt')->willReturn(false);

        $result = new LoginAction($guard)->handle('ada@example.test', 'wrong-pass', false);

        self::assertSame(LoginResult::InvalidCredentials, $result);
    }
}
